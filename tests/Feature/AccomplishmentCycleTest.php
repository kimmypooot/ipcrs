<?php

namespace Tests\Feature;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

/**
 * The second half of an IPCR: after the period, the immediate supervisor rates the accomplishments
 * from the records ("there is no need for self rating"), discusses the assessment with the employee,
 * and the Head of Office gives the final rating (CSC MC No. 06, s. 2012, Stage 3).
 */
class AccomplishmentCycleTest extends TestCase
{
    use BuildsIpcrs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSpms();
    }

    /**
     * @return array<string, mixed>
     */
    private function rated(): array
    {
        return ['core' => [[
            'cpi_label' => 'Lowered', 'measure' => '1% processed', 'accomplishment' => 'Processed 120 of 120',
            'rating' => ['quality' => 5, 'efficiency' => 4, 'timeliness' => null, 'average' => 1],
            '__origin_row_ref' => 'forged', 'cascade_users' => [99], 'smuggled' => 'x',
        ], ['cpi_label' => 'An extra row', 'measure' => 'added after approval']], 'comments' => 'Good semester'];
    }

    public function test_nobody_rates_before_the_plan_is_approved(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Draft);

        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => []])->assertForbidden();
        $this->actingAs($head)->post(route('forms.accomplishment.submit', $ipcr))->assertForbidden();
    }

    public function test_there_is_no_self_rating_the_employee_cannot_enter_accomplishments_or_ratings(): void
    {
        ['staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved);

        $this->actingAs($staff)->put(route('forms.accomplishment.save', $ipcr), ['data' => ['core' => [['accomplishment' => 'I was great', 'rating' => ['quality' => 5]]]]])->assertForbidden();
        $this->actingAs($staff)->post(route('forms.accomplishment.submit', $ipcr))->assertForbidden();
        $this->actingAs($staff)->get(route('forms.edit', $ipcr))->assertForbidden();
        $this->actingAs($director)->put(route('forms.accomplishment.save', $ipcr), ['data' => []])->assertForbidden();
    }

    public function test_saving_the_rating_cannot_change_the_approved_targets(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved, ['data' => ['core' => [$this->row()], 'support' => [], 'strategic' => [], 'approval' => ['comments' => 'plan ok']]]);

        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => $this->rated()])->assertSessionHas('status');

        $data = $ipcr->refresh()->data;
        $row = $data['core'][0];

        $this->assertSame('Output', $row['cpi_label'], 'a target column keeps its approved value');
        $this->assertSame('100% processed', $row['measure']);
        $this->assertSame('Processed 120 of 120', $row['accomplishment']);
        $this->assertEquals(4.5, $row['rating']['average'], 'the average is worked out on the server');
        $this->assertCount(1, $data['core'], 'a row cannot be added after approval');
        $this->assertArrayNotHasKey('smuggled', $row);
        $this->assertArrayNotHasKey('cascade_users', $row);
        $this->assertArrayNotHasKey('__origin_row_ref', $row);
        $this->assertSame('Good semester', $data['comments']);
        $this->assertSame('plan ok', $data['approval']['comments']);
        $this->assertSame(FormStatus::Approved, $ipcr->status);
    }

    public function test_the_whole_cycle_ends_with_the_head_of_offices_final_rating(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved);
        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => $this->rated()]);

        // It must be discussed with the employee before it goes up.
        $this->actingAs($head)->post(route('forms.accomplishment.submit', $ipcr))->assertForbidden();
        $this->actingAs($head)->post(route('forms.acknowledge', $ipcr))->assertForbidden();
        $this->actingAs($staff)->post(route('forms.acknowledge', $ipcr))->assertSessionHas('status');
        $this->assertSame($staff->id, $ipcr->refresh()->signoff('discussed')['by']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $head->id, 'type' => 'discussed']);

        $this->actingAs($staff)->post(route('forms.accomplishment.submit', $ipcr))->assertForbidden();
        $this->actingAs($head)->post(route('forms.accomplishment.submit', $ipcr))->assertSessionHas('status');

        $ipcr->refresh();
        $this->assertSame(AccomplishmentStatus::ForApproval, $ipcr->accomplishment_status);
        $this->assertSame(FormStatus::Approved, $ipcr->status);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $director->id, 'type' => 'accomplishment_submitted']);

        // While it waits, the supervisor can no longer change it.
        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => []])->assertForbidden();

        // Only the Head of Office gives the final rating.
        $this->actingAs($head)->post(route('forms.accomplishment.approve', $ipcr))->assertForbidden();
        $this->actingAs($staff)->post(route('forms.accomplishment.approve', $ipcr))->assertForbidden();
        $this->actingAs($director)->post(route('forms.accomplishment.approve', $ipcr), ['comments' => 'Well done'])->assertSessionHas('status');

        $ipcr->refresh();
        $this->assertSame(AccomplishmentStatus::Approved, $ipcr->accomplishment_status);
        $this->assertSame(FormStatus::Approved, $ipcr->status);
        $this->assertSame('Well done', $ipcr->data['accomplishment_review']['approval']['comments']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $staff->id, 'type' => 'accomplishment_approved']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $head->id, 'type' => 'accomplishment_approved']);
        $this->assertDatabaseHas('form_revisions', ['pcr_form_id' => $ipcr->id, 'event' => 'accomplishment approved', 'status' => 'approved']);

        // The final rating is final, and printing still works.
        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => []])->assertForbidden();
        $this->actingAs($staff)->get(route('forms.print', $ipcr))->assertOk();
    }

    public function test_changing_the_rating_after_the_discussion_means_it_must_be_discussed_again(): void
    {
        ['head' => $head, 'staff' => $staff, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved);
        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => $this->rated()]);
        $this->actingAs($staff)->post(route('forms.acknowledge', $ipcr));
        $this->assertNotNull($ipcr->refresh()->signoff('discussed'));

        // The same rating saved again leaves the discussion in place; a different one voids it.
        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => $this->rated()]);
        $this->assertNotNull($ipcr->refresh()->signoff('discussed'));

        $changed = $this->rated();
        $changed['core'][0]['rating']['quality'] = 3;
        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => $changed]);

        $this->assertNull($ipcr->refresh()->signoff('discussed'));
        $this->actingAs($head)->post(route('forms.accomplishment.submit', $ipcr))->assertForbidden();
    }

    public function test_returning_the_rating_needs_a_reason_and_reopens_it_for_the_supervisor(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved, [
            'accomplishment_status' => AccomplishmentStatus::ForApproval,
            'data' => ['core' => [$this->row(['accomplishment' => 'Done'])], 'support' => [], 'strategic' => [], 'signoffs' => ['discussed' => ['by' => 1, 'at' => '2026-07-01 08:00:00']]],
        ]);

        $this->actingAs($director)->post(route('forms.accomplishment.return', $ipcr), ['reason' => '  '])->assertSessionHasErrors('reason');
        $this->actingAs($director)->post(route('forms.accomplishment.return', $ipcr), ['reason' => 'Attach the evidence'])->assertSessionHas('status');

        $ipcr->refresh();
        $this->assertSame(AccomplishmentStatus::Returned, $ipcr->accomplishment_status);
        $this->assertSame(FormStatus::Approved, $ipcr->status, 'the approved plan is not disturbed');
        $this->assertSame('Attach the evidence', $ipcr->data['accomplishment_review']['return']['reason']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $head->id, 'type' => 'accomplishment_returned']);
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $staff->id, 'type' => 'accomplishment_returned']);

        $this->actingAs($head)->put(route('forms.accomplishment.save', $ipcr), ['data' => ['core' => [['accomplishment' => 'With evidence']]]])->assertSessionHas('status');
        $this->actingAs($staff)->post(route('forms.acknowledge', $ipcr))->assertSessionHas('status');
        $this->actingAs($head)->post(route('forms.accomplishment.submit', $ipcr))->assertSessionHas('status');

        $this->assertSame(AccomplishmentStatus::ForApproval, $ipcr->refresh()->accomplishment_status);
    }

    public function test_nothing_to_approve_when_the_rating_was_not_submitted(): void
    {
        ['director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved);

        $this->actingAs($director)->post(route('forms.accomplishment.approve', $ipcr))->assertForbidden();
        $this->actingAs($director)->post(route('forms.accomplishment.return', $ipcr), ['reason' => 'x'])->assertForbidden();
    }

    public function test_the_forms_page_tells_each_person_what_they_can_do(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved);

        $this->actingAs($head)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page
            ->where('form.accomplishment.can.editAccomplishment', true)
            ->where('form.accomplishment.can.submitAccomplishment', false));

        $this->actingAs($staff)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page
            ->where('form.accomplishment.can.editAccomplishment', false)
            ->where('form.can.acknowledge', true));

        $ipcr->update(['accomplishment_status' => AccomplishmentStatus::ForApproval]);

        $this->actingAs($director)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page
            ->where('form.accomplishment.can.approveAccomplishment', true)
            ->where('form.accomplishment.can.returnAccomplishment', true));
        $this->actingAs($head)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page->where('form.accomplishment.can.approveAccomplishment', false));
    }

    public function test_accomplishments_waiting_for_the_head_of_office_count_for_them_only(): void
    {
        ['head' => $head, 'director' => $director] = $this->ipcr(FormStatus::Approved, ['accomplishment_status' => AccomplishmentStatus::ForApproval]);

        $this->actingAs($director)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('counts.to_review', 1)->has('to_review', 1));
        $this->actingAs($head)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('counts.to_review', 0));
        $this->assertInstanceOf(User::class, $head);
    }
}
