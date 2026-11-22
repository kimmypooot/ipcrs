<?php

namespace Tests\Feature;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\FormFunction;
use App\Models\FormTemplate;
use App\Models\PcrForm;
use App\Models\Signatory;
use App\Models\Standard;
use App\Models\User;
use Database\Factories\PcrFormFactory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAndPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_admin_area_is_for_administrators_only(): void
    {
        foreach (['templates.index', 'standards.index', 'functions.index'] as $route) {
            $this->actingAs(User::factory()->create())->get(route($route))->assertForbidden();
            $this->actingAs(User::factory()->unitHead()->create())->get(route($route))->assertForbidden();
            $this->actingAs(User::factory()->management()->create())->get(route($route))->assertForbidden();
            $this->actingAs(User::factory()->admin()->create())->get(route($route))->assertOk();
        }
    }

    public function test_an_administrator_sees_every_level_of_the_directory(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('auth.permissions', ['administer', 'monitor', 'review', 'ratings']));

        $this->actingAs(User::factory()->create())->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('auth.permissions', []));
    }

    public function test_an_administrator_builds_a_template_column_by_column(): void
    {
        $admin = User::factory()->admin()->create();
        $type = PcrFormFactory::templateFor(FormKind::Ipcr)->type;

        $this->actingAs($admin)->post(route('templates.store'), ['name' => 'IPCR v2027', 'form_type_id' => $type->id])->assertRedirect();
        $template = FormTemplate::where('name', 'IPCR v2027')->sole();
        $this->assertFalse($template->is_active);

        $this->actingAs($admin)->post(route('templates.fields.save', $template), ['label' => 'Output', 'field_key' => 'cpi_label', 'data_type' => 'text', 'entry_type' => 'target', 'active' => true, 'cascadable' => true]);
        $this->actingAs($admin)->post(route('templates.fields.save', $template), ['label' => 'Rating', 'field_key' => 'rating', 'data_type' => 'field_group', 'active' => true]);
        $this->actingAs($admin)->post(route('templates.sub.save', [$template, 'rating']), ['label' => 'Q', 'field_key' => 'quality', 'data_type' => 'int']);
        $this->actingAs($admin)->post(route('templates.sub.save', [$template, 'rating']), ['label' => 'A', 'field_key' => 'average', 'data_type' => 'calculated', 'formula' => "\$FIELD['rating.quality']"]);

        $schema = $template->refresh()->schema;
        $this->assertSame(['cpi_label', 'rating'], $schema['field_keys']);
        $this->assertTrue($schema['fields'][0]['cascadable']);
        $this->assertSame(['quality', 'average'], array_column($schema['fields'][1]['sub_fields'], 'field_key'));

        $this->actingAs($admin)->post(route('templates.fields.save', $template), ['label' => 'Again', 'field_key' => 'cpi_label', 'data_type' => 'text'])->assertSessionHas('error');

        $this->actingAs($admin)->put(route('templates.fields.order', $template), ['order' => ['rating', 'cpi_label']]);
        $this->assertSame(['rating', 'cpi_label'], $template->refresh()->schema['field_keys']);

        $this->actingAs($admin)->postJson(route('templates.formula', $template), ['formula' => "\$FIELD['rating.quality'] + 1"])->assertJson(['valid' => true]);
        $this->actingAs($admin)->postJson(route('templates.formula', $template), ['formula' => 'NOPE('])->assertJson(['valid' => false]);
    }

    public function test_the_layout_in_use_or_with_forms_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $inUse = PcrFormFactory::templateFor(FormKind::Ipcr);

        $this->actingAs($admin)->delete(route('templates.destroy', $inUse))->assertSessionHas('error');

        $spare = $inUse->replicate(['legacy_id']);
        $spare->is_active = false;
        $spare->save();
        PcrForm::factory()->create(['form_template_id' => $spare->id]);
        $this->actingAs($admin)->delete(route('templates.destroy', $spare))->assertSessionHas('error');

        $unused = $inUse->replicate();
        $unused->is_active = false;
        $unused->save();
        $this->actingAs($admin)->delete(route('templates.destroy', $unused))->assertRedirect(route('templates.index'));
        $this->assertModelMissing($unused);
    }

    public function test_standards_are_added_edited_and_switched_off(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('standards.store'), ['strategic_objective' => 'SO1', 'indicator' => 'Processed', 'target' => '100%', 'is_active' => true]);
        $standard = Standard::sole();

        $this->actingAs($admin)->put(route('standards.update', $standard), ['strategic_objective' => 'SO1', 'indicator' => 'Processed on time', 'is_active' => true]);
        $this->assertSame('Processed on time', $standard->refresh()->indicator);

        $this->actingAs($admin)->post(route('standards.toggle', $standard));
        $this->assertFalse($standard->refresh()->is_active);

        $this->actingAs(User::factory()->create())->getJson(route('lookup.standards', ['q' => 'Processed']))->assertJsonCount(0, 'data');
    }

    public function test_function_weights_are_kept_by_an_administrator(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('functions.store'), [
            'key' => 'special', 'name' => 'Special', 'is_active' => true, 'locked' => [['count' => 4, 'percent' => 10]],
        ])->assertSessionHasNoErrors();

        $function = FormFunction::where('key', 'special')->sole();
        $this->assertEquals(['4' => 0.1], $function->locked_weights);

        $this->actingAs($admin)->post(route('functions.store'), ['key' => 'Bad Key', 'name' => 'x'])->assertSessionHasErrors('key');
    }

    public function test_the_print_follows_the_legacy_sheet(): void
    {
        $head = User::factory()->unitHead()->create();
        $staff = User::factory()->create(['name' => 'Ana Reyes', 'position' => 'Administrative Aide']);
        $officeHead = Signatory::create(['name' => 'Dir. Maria Cruz', 'position' => 'Director IV', 'office' => 'Regional Office']);

        $form = PcrForm::factory()->create([
            'user_id' => $staff->id,
            'office_head_id' => $officeHead->id,
            'status' => FormStatus::Approved,
            'data' => ['core' => [[
                'cpi_label' => 'Process requests', 'measure' => '100% in 3 days', 'accomplishment' => 'Done',
                'rating' => ['quality' => 4, 'efficiency' => 5, 'timeliness' => null, 'average' => 4.5],
            ]], 'support' => [], 'strategic' => [], 'comments' => 'Keep it up'],
        ]);

        $this->actingAs($staff)->get(route('forms.print', $form))->assertOk()
            ->assertSee('Individual Performance Commitment and Review (IPCR)', false)
            ->assertSee('ANA REYES', false)
            ->assertSee('Reviewed by:', false)
            ->assertSee('DIR. MARIA CRUZ', false)
            ->assertSee('Rating Scale', false)
            ->assertSee('Core (100%)', false)
            ->assertSee('Final Average Rating', false)
            ->assertSee('Discussed with:', false)
            ->assertSee('Final Rating by:', false)
            ->assertSee('Keep it up', false);

        $this->actingAs($staff)->get(route('forms.print', [$form, 'section' => 'target']))->assertOk()
            ->assertSee('Process requests', false)
            ->assertDontSee('Done', false);
    }
}
