<?php

namespace Tests\Feature;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\User;
use Database\Factories\PcrFormFactory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderFieldTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_an_administrator_adds_edits_orders_and_removes_header_fields(): void
    {
        $admin = User::factory()->admin()->create();
        $template = PcrFormFactory::templateFor(FormKind::Ipcr);

        $this->actingAs($admin)->post(route('templates.headers.save', $template), ['label' => 'Unit', 'field_key' => 'unit', 'data_type' => 'text', 'active' => true])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('templates.headers.save', $template), ['label' => 'Rating period', 'field_key' => 'period', 'data_type' => 'tuple', 'tuple_values' => "1st\n2nd", 'active' => true, 'required' => true]);

        $headers = $template->refresh()->schema['header_fields'];
        $this->assertSame(['unit', 'period'], array_column($headers, 'field_key'));
        $this->assertSame(['1st', '2nd'], $headers[1]['tuple_values']);
        $this->assertArrayNotHasKey('cascadable', $headers[0]);

        $this->actingAs($admin)->post(route('templates.headers.save', $template), ['label' => 'Office', 'field_key' => 'ignored', 'data_type' => 'text', 'field_index' => 0, 'active' => true]);
        $this->assertSame(['unit', 'Office'], [$template->refresh()->schema['header_fields'][0]['field_key'], $template->schema['header_fields'][0]['label']], 'the key is fixed once made');

        $this->actingAs($admin)->put(route('templates.headers.order', $template), ['order' => ['period', 'unit']]);
        $this->assertSame(['period', 'unit'], array_column($template->refresh()->schema['header_fields'], 'field_key'));

        $this->actingAs($admin)->delete(route('templates.headers.delete', [$template, 'period']));
        $this->assertSame(['unit'], array_column($template->refresh()->schema['header_fields'], 'field_key'));
    }

    public function test_a_header_field_cannot_take_a_key_the_form_already_uses_or_be_a_group(): void
    {
        $admin = User::factory()->admin()->create();
        $template = PcrFormFactory::templateFor(FormKind::Ipcr);

        foreach (['core', 'comments', 'approval'] as $reserved) {
            $this->actingAs($admin)->post(route('templates.headers.save', $template), ['label' => 'x', 'field_key' => $reserved, 'data_type' => 'text'])->assertSessionHas('error');
        }

        $this->actingAs($admin)->post(route('templates.headers.save', $template), ['label' => 'x', 'field_key' => 'grp', 'data_type' => 'field_group'])->assertSessionHasErrors('data_type');
        $this->assertSame([], $template->refresh()->schema['header_fields']);
    }

    public function test_only_administrators_edit_header_fields(): void
    {
        $template = PcrFormFactory::templateFor(FormKind::Ipcr);

        $this->actingAs(User::factory()->management()->create())
            ->post(route('templates.headers.save', $template), ['label' => 'x', 'data_type' => 'text'])->assertForbidden();
    }

    public function test_header_values_are_saved_with_the_form_and_unknown_keys_are_not(): void
    {
        $staff = User::factory()->create();
        $template = PcrFormFactory::templateFor(FormKind::Ipcr);
        $template->update(['schema' => [...$template->schema, 'header_fields' => [
            ['field_key' => 'unit', 'label' => 'Unit', 'data_type' => 'text', 'active' => true],
            ['field_key' => 'total', 'label' => 'Total', 'data_type' => 'calculated', 'active' => true, 'formula' => "\$FIELD['unit_count'] * 2"],
        ]]]);
        $head = User::factory()->unitHead()->create();
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Cascaded)->create(['user_id' => $head->id]);
        $form = PcrForm::factory()->create(['user_id' => $staff->id, 'cascaded_from' => $dpcr->id]);

        $this->actingAs($head)->put(route('forms.update', $form), ['data' => [
            'core' => [], 'unit' => 'Planning Division', 'unit_count' => 3, 'smuggled' => 'x',
        ]])->assertSessionHas('status');

        $data = $form->refresh()->data;
        $this->assertSame('Planning Division', $data['unit']);
        $this->assertEquals(6, $data['total'], 'a calculated header field is worked out on the server');
        $this->assertArrayNotHasKey('smuggled', $data);
        $this->assertArrayNotHasKey('unit_count', $data);
    }

    public function test_the_form_page_receives_only_the_active_header_fields(): void
    {
        $staff = User::factory()->create();
        $template = PcrFormFactory::templateFor(FormKind::Ipcr);
        $template->update(['schema' => [...$template->schema, 'header_fields' => [
            ['field_key' => 'unit', 'label' => 'Unit', 'data_type' => 'text', 'active' => true],
            ['field_key' => 'hidden', 'label' => 'Hidden', 'data_type' => 'text', 'active' => false],
        ]]]);
        $form = PcrForm::factory()->create(['user_id' => $staff->id, 'data' => ['unit' => 'ESD']]);

        $this->actingAs($staff)->get(route('forms.show', $form))->assertInertia(fn ($page) => $page
            ->has('form.schema.header_fields', 1)
            ->where('form.schema.header_fields.0.field_key', 'unit')
            ->where('form.data.unit', 'ESD'));
    }
}
