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

class PcrCascadeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        // A cascade needs a layout for the forms it creates.
        PcrFormFactory::templateFor(FormKind::Ipcr);
    }

    /**
     * @param  list<int>  $assignees
     * @return array<string, mixed>
     */
    private function row(string $measure, array $assignees): array
    {
        return ['cpi_label' => 'Output', 'measure' => $measure, 'cascade_users' => $assignees];
    }

    public function test_a_dpcr_cascades_one_ipcr_per_person_with_only_their_rows(): void
    {
        $head = User::factory()->unitHead()->create();
        [$ana, $ben] = User::factory()->count(2)->create();

        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->create([
            'user_id' => $head->id,
            'data' => ['core' => [$this->row('Both', [$ana->id, $ben->id]), $this->row('Ana only', [$ana->id])], 'support' => [], 'strategic' => []],
        ]);

        $this->actingAs($head)->post(route('forms.cascade', $dpcr))->assertSessionHas('status');

        $this->assertSame(FormStatus::Cascaded, $dpcr->refresh()->status);
        $anaForm = PcrForm::where('user_id', $ana->id)->sole();
        $benForm = PcrForm::where('user_id', $ben->id)->sole();

        $this->assertSame(FormKind::Ipcr, $anaForm->kind());
        $this->assertSame($dpcr->id, $anaForm->cascaded_from);
        $this->assertSame(FormStatus::Draft, $anaForm->status);
        $this->assertCount(2, $anaForm->data['core']);
        $this->assertCount(1, $benForm->data['core']);
        $this->assertTrue($anaForm->data['core'][0]['__locked_from_parent']);
        $this->assertSame("{$dpcr->id}:core:0", $anaForm->data['core'][0]['__origin_row_ref']);
        $this->assertArrayNotHasKey('cascade_users', $anaForm->data['core'][0]);
        $this->assertSame($head->id, $anaForm->supervisor->user_id, 'the unit head reviews the IPCR');
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $ana->id, 'type' => 'cascaded']);
    }

    public function test_a_form_is_cascaded_once_and_needs_someone_to_cascade_to(): void
    {
        $head = User::factory()->unitHead()->create();
        $staff = User::factory()->create();
        $empty = PcrForm::factory()->ofKind(FormKind::Dpcr)->create(['user_id' => $head->id, 'data' => ['core' => [$this->row('Nobody', [])]]]);

        $this->actingAs($head)->post(route('forms.cascade', $empty))->assertSessionHas('error');

        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->create(['user_id' => $head->id, 'data' => ['core' => [$this->row('One', [$staff->id])]]]);
        $this->actingAs($head)->post(route('forms.cascade', $dpcr))->assertSessionHas('status');
        $this->actingAs($head)->post(route('forms.cascade', $dpcr))->assertForbidden();
    }

    public function test_only_the_owner_can_cascade(): void
    {
        $head = User::factory()->unitHead()->create();
        $staff = User::factory()->create();
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->create(['user_id' => $head->id, 'data' => ['core' => [$this->row('One', [$staff->id])]]]);

        $this->actingAs(User::factory()->unitHead()->create())->post(route('forms.cascade', $dpcr))->assertForbidden();
        $this->actingAs($staff)->post(route('forms.cascade', $dpcr))->assertForbidden();
    }

    public function test_an_opcr_gives_a_field_office_head_an_fopcr_and_a_division_head_a_dpcr(): void
    {
        $director = User::factory()->management()->create();
        $division = User::factory()->unitHead()->inOffice('Planning and Systems Division')->create();
        $field = User::factory()->unitHead()->inOffice('CSC Field Office - Samar')->create();

        // Both layouts must exist for the OPCR to cascade into.
        PcrFormFactory::templateFor(FormKind::Dpcr);
        PcrFormFactory::templateFor(FormKind::Fopcr);

        $opcr = PcrForm::factory()->ofKind(FormKind::Opcr)->create([
            'user_id' => $director->id,
            'data' => ['core' => [$this->row('Everyone', [$division->id, $field->id])]],
        ]);

        $this->actingAs($director)->post(route('forms.cascade', $opcr))->assertSessionHas('status');

        $this->assertSame(FormKind::Dpcr, PcrForm::where('user_id', $division->id)->sole()->kind());
        $this->assertSame(FormKind::Fopcr, PcrForm::where('user_id', $field->id)->sole()->kind());
        $this->assertSame(FormStatus::Cascaded, $opcr->refresh()->status);
    }

    public function test_recascading_pushes_a_changed_row_and_adds_a_new_person(): void
    {
        $head = User::factory()->unitHead()->create();
        [$ana, $ben] = User::factory()->count(2)->create();

        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->create([
            'user_id' => $head->id,
            'data' => ['core' => [$this->row('Process 100%', [$ana->id])], 'support' => [], 'strategic' => []],
        ]);
        $this->actingAs($head)->post(route('forms.cascade', $dpcr));
        $dpcr->refresh();

        $dpcr->update(['data' => ['core' => [$this->row('Process 95%', [$ana->id, $ben->id])], 'support' => [], 'strategic' => []]]);

        $this->actingAs($head)->post(route('forms.recascade', $dpcr))->assertSessionHas('status');

        $this->assertSame('Process 95%', PcrForm::where('user_id', $ana->id)->sole()->data['core'][0]['measure']);
        $this->assertSame('Process 95%', PcrForm::where('user_id', $ben->id)->sole()->data['core'][0]['measure']);
    }

    public function test_an_opcr_is_never_submitted_for_approval(): void
    {
        $director = User::factory()->management()->create();
        $opcr = PcrForm::factory()->ofKind(FormKind::Opcr)->create(['user_id' => $director->id, 'data' => ['core' => [$this->row('x', [])]]]);

        $this->actingAs($director)->post(route('forms.submit', $opcr))->assertForbidden();
    }
}
