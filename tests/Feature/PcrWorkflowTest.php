<?php

namespace Tests\Feature;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\User;
use App\Support\Pcr\Weights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

/**
 * The IPCR's plan, as CSC MC No. 06, s. 2012 has it: the ratee commits to the targets agreed with
 * them, the immediate supervisor (the unit head who cascaded it) prepares and submits, and the
 * Head of Office approves.
 */
class PcrWorkflowTest extends TestCase
{
    use BuildsIpcrs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSpms();
    }

    public function test_an_ipcr_is_never_created_directly_only_cascaded(): void
    {
        $head = User::factory()->unitHead()->create();

        foreach ([User::factory()->create(), $head, User::factory()->management()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->post(route('forms.store'), ['kind' => 'IPCR', 'period_name' => 'Annual'])->assertForbidden();
        }

        $this->actingAs($head)->get(route('forms.index', 'mine'))
            ->assertInertia(fn ($page) => $page->has('creatable', 2)->where('creatable.0.value', 'DPCR')->where('creatable.1.value', 'FOPCR'));
    }

    public function test_the_ratee_commits_then_the_unit_head_submits_to_the_head_of_office(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr();

        // The supervisor cannot send it up before the employee has committed.
        $this->actingAs($head)->post(route('forms.submit', $ipcr))->assertForbidden();

        $this->actingAs($staff)->post(route('forms.commit', $ipcr))->assertSessionHas('status');
        $this->assertSame($staff->id, $ipcr->refresh()->signoff('commit')['by']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $head->id, 'type' => 'committed']);

        // The ratee cannot submit their own IPCR; the supervisor does.
        $this->actingAs($staff)->post(route('forms.submit', $ipcr))->assertForbidden();
        $this->actingAs($head)->post(route('forms.submit', $ipcr))->assertSessionHas('status');

        $ipcr->refresh();
        $this->assertSame(FormStatus::ForApproval, $ipcr->status);
        $this->assertNotNull($ipcr->form_template_version_id, 'the layout is frozen when the plan is submitted');
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $director->id, 'pcr_form_id' => $ipcr->id, 'type' => 'submitted']);
        $this->assertDatabaseMissing('pcr_notifications', ['user_id' => $head->id, 'type' => 'submitted']);
    }

    public function test_an_empty_plan_cannot_be_submitted(): void
    {
        ['head' => $head, 'staff' => $staff, 'ipcr' => $ipcr] = $this->ipcr();
        $ipcr->update(['data' => ['core' => [], 'support' => [], 'strategic' => []]]);

        $this->actingAs($staff)->post(route('forms.commit', $ipcr));
        $this->actingAs($head)->post(route('forms.submit', $ipcr))->assertSessionHas('error');

        $this->assertSame(FormStatus::Draft, $ipcr->refresh()->status);
    }

    public function test_changing_the_plan_voids_the_commitment(): void
    {
        ['head' => $head, 'staff' => $staff, 'ipcr' => $ipcr] = $this->ipcr();
        $this->actingAs($staff)->post(route('forms.commit', $ipcr));

        // Saving the same plan again keeps the commitment; changing a target voids it.
        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => ['core' => [$this->row()]]]);
        $this->assertNotNull($ipcr->refresh()->signoff('commit'));

        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => ['core' => [$this->row(['measure' => '95% processed'])]]]);
        $this->assertNull($ipcr->refresh()->signoff('commit'));
        $this->actingAs($head)->post(route('forms.submit', $ipcr))->assertForbidden();
    }

    public function test_only_the_head_of_office_approves_or_returns_the_plan(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::ForApproval);

        $this->actingAs($staff)->post(route('forms.approve', $ipcr))->assertForbidden();
        $this->actingAs($head)->post(route('forms.approve', $ipcr))->assertForbidden();
        $this->actingAs(User::factory()->unitHead()->create())->post(route('forms.approve', $ipcr))->assertForbidden();
        $this->actingAs($director)->post(route('forms.approve', $ipcr), ['comments' => 'Approved for the period'])->assertSessionHas('status');

        $ipcr->refresh();
        $this->assertSame(FormStatus::Approved, $ipcr->status);
        $this->assertSame('Approved for the period', $ipcr->data['approval']['comments']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $staff->id, 'type' => 'approved']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $head->id, 'type' => 'approved']);
    }

    public function test_returning_needs_a_reason_and_sends_the_plan_back_to_the_unit_head(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::ForApproval);

        $this->actingAs($director)->post(route('forms.return', $ipcr), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($director)->post(route('forms.return', $ipcr), ['reason' => 'Targets below the office standard'])->assertSessionHas('status');

        $this->assertSame(FormStatus::Returned, $ipcr->refresh()->status);
        $this->assertSame('Targets below the office standard', $ipcr->data['return']['reason']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $head->id, 'type' => 'returned']);

        $this->actingAs($head)->get(route('forms.edit', $ipcr))->assertOk();
        $this->actingAs($staff)->get(route('forms.edit', $ipcr))->assertForbidden();
    }

    public function test_the_ratee_never_edits_their_own_ipcr(): void
    {
        ['staff' => $staff, 'ipcr' => $ipcr] = $this->ipcr();

        $this->actingAs($staff)->get(route('forms.edit', $ipcr))->assertForbidden();
        $this->actingAs($staff)->put(route('forms.update', $ipcr), ['data' => ['core' => [$this->row(['measure' => 'Easier target'])]]])->assertForbidden();
        $this->actingAs($staff)->get(route('forms.show', $ipcr))->assertOk()
            ->assertInertia(fn ($page) => $page->where('form.can.update', false)->where('form.can.commit', true));
    }

    public function test_an_approved_plan_is_frozen(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved);

        $this->actingAs($head)->get(route('forms.edit', $ipcr))->assertOk()
            ->assertInertia(fn ($page) => $page->where('form.can.update', false)->where('form.accomplishment.can.editAccomplishment', true));
        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => []])->assertForbidden();
        $this->actingAs($head)->post(route('forms.archive', $ipcr))->assertSessionHas('error');
    }

    public function test_saving_works_out_the_rating_average_on_the_server(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr();

        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => [
            'core' => [$this->row(['rating' => ['quality' => 5, 'efficiency' => 4, 'timeliness' => null, 'average' => 1]])],
        ]])->assertSessionHas('status');

        $this->assertEquals(4.5, $ipcr->refresh()->data['core'][0]['rating']['average']);
    }

    public function test_a_template_formula_decides_the_average_when_it_has_one(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr();
        $template = $ipcr->template;
        $schema = $template->schema;
        $schema['fields'][3]['sub_fields'][3]['formula'] = "ROUND(\$FIELD['rating.quality'] * 0.6 + \$FIELD['rating.efficiency'] * 0.4, 2)";
        $template->update(['schema' => $schema]);

        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => [
            'core' => [$this->row(['rating' => ['quality' => 5, 'efficiency' => 3, 'timeliness' => null, 'average' => null]])],
        ]])->assertSessionHas('status');

        $this->assertEquals(4.2, $ipcr->refresh()->data['core'][0]['rating']['average']);
    }

    public function test_a_cascaded_rows_locked_columns_cannot_be_changed_or_dropped(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr();
        $ipcr->update(['data' => ['core' => [$this->row(['__origin_row_ref' => '1:core:0', '__locked_from_parent' => true, '__origin_form_id' => 1])], 'support' => [], 'strategic' => []]]);

        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => [
            'core' => [$this->row(['measure' => 'Lowered the target', 'accomplishment' => 'Done', '__origin_row_ref' => '1:core:0'])],
        ]])->assertSessionHas('status');

        $row = $ipcr->refresh()->data['core'][0];
        $this->assertSame('100% processed', $row['measure'], 'a locked column keeps the office standard: an individual standard is never lower');
        $this->assertSame('Done', $row['accomplishment'], 'an unlocked column is editable');

        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => ['core' => []]])->assertSessionHas('status');
        $this->assertCount(1, $ipcr->refresh()->data['core'], 'a cascaded row cannot be removed by leaving it out');
    }

    public function test_a_row_cannot_claim_to_be_cascaded(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr();

        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => [
            'core' => [$this->row(['__locked_from_parent' => true, '__origin_row_ref' => '9:core:0'])],
        ]]);

        $this->assertArrayNotHasKey('__origin_row_ref', $ipcr->refresh()->data['core'][0]);
    }

    public function test_who_can_open_an_ipcr(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr();
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('forms.show', $ipcr))->assertForbidden();
        $this->actingAs($other)->get(route('forms.edit', $ipcr))->assertForbidden();

        foreach ([$staff, $head, $director, User::factory()->management()->create()] as $user) {
            $this->actingAs($user)->get(route('forms.show', $ipcr))->assertOk();
        }
    }

    public function test_the_lists_are_scoped(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::ForApproval);

        $this->actingAs($staff)->get(route('forms.index', 'review'))->assertForbidden();
        $this->actingAs($staff)->get(route('forms.index', 'monitor'))->assertForbidden();

        // The unit head supervises it; the Head of Office has it waiting for approval.
        $this->actingAs($head)->get(route('forms.index', 'review'))->assertInertia(fn ($page) => $page->has('forms.data', 1)->where('forms.data.0.id', $ipcr->id));
        $this->actingAs($director)->get(route('forms.index', 'review'))->assertInertia(fn ($page) => $page->has('forms.data', 1)->where('badges.reviews', 1));
        $this->actingAs($head)->get(route('forms.index', 'review'))->assertInertia(fn ($page) => $page->where('badges.reviews', 0));
    }

    public function test_only_drafts_without_children_can_be_deleted(): void
    {
        ['head' => $head, 'staff' => $staff, 'dpcr' => $dpcr, 'ipcr' => $ipcr] = $this->ipcr();

        $this->actingAs($head)->delete(route('forms.destroy', $dpcr))->assertForbidden();
        $this->actingAs($staff)->delete(route('forms.destroy', $ipcr))->assertForbidden();
        $this->actingAs($head)->delete(route('forms.destroy', $ipcr))->assertSessionHas('status');
        $this->assertModelMissing($ipcr);
    }

    public function test_the_default_function_weights_follow_the_number_of_active_functions(): void
    {
        $weights = Weights::distribution();

        $this->assertEquals(['core' => 0.6, 'support' => 0.2, 'strategic' => 0.2], array_map(fn ($w) => round($w, 2), $weights));
    }

    public function test_an_opcr_is_never_submitted_for_approval(): void
    {
        $this->seedSpms();
        $director = User::factory()->management()->create();
        $opcr = PcrForm::factory()->ofKind(FormKind::Opcr)->create(['user_id' => $director->id, 'data' => ['core' => [$this->row()]]]);

        $this->actingAs($director)->post(route('forms.submit', $opcr))->assertForbidden();
    }
}
