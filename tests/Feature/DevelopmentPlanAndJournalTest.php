<?php

namespace Tests\Feature;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormStatus;
use App\Models\CoachingEntry;
use App\Models\DevelopmentPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

/**
 * The Professional Development Plan (SPMS Annex K) and the Monitoring and Coaching Journal (Annex H).
 */
class DevelopmentPlanAndJournalTest extends TestCase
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
    private function finalRated(float $average, array $extra = []): array
    {
        return $this->ipcr(FormStatus::Approved, [
            'accomplishment_status' => AccomplishmentStatus::Approved,
            'period_end' => now()->year.'-06-30',
            'data' => ['core' => [$this->row(['rating' => ['quality' => $average, 'efficiency' => null, 'timeliness' => null, 'average' => $average]])], 'support' => [], 'strategic' => []],
            ...$extra,
        ]);
    }

    public function test_a_final_rating_below_satisfactory_needs_a_development_plan_due_a_month_after_the_period(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->finalRated(2.0);

        $this->actingAs($head)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page
            ->where('form.development_plan.needed', true)
            ->where('form.development_plan.due', now()->year.'-07-30')
            ->where('form.development_plan.can_manage', true));
    }

    public function test_a_satisfactory_or_better_rating_needs_none(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->finalRated(3.0);

        $this->actingAs($head)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page->where('form.development_plan.needed', false)->where('form.development_plan.can_manage', false));
        $this->actingAs($head)->put(route('forms.development-plan', $ipcr), ['aim' => 'x'])->assertForbidden();
    }

    public function test_the_supervisor_prepares_the_plan_and_the_employee_is_told_but_cannot_write_it(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->finalRated(1.8);

        $this->actingAs($staff)->put(route('forms.development-plan', $ipcr), ['aim' => 'Better'])->assertForbidden();
        $this->actingAs($director)->put(route('forms.development-plan', $ipcr), ['aim' => 'Better'])->assertForbidden();

        $this->actingAs($head)->put(route('forms.development-plan', $ipcr), [
            'aim' => 'Improve turnaround', 'objective' => 'Process within 3 days', 'target_date' => '2026-09-30', 'review_date' => '2026-10-31',
            'task' => 'Attend the records course', 'notice_given_on' => '2026-07-15',
        ])->assertSessionHas('status');

        $plan = DevelopmentPlan::where('pcr_form_id', $ipcr->id)->sole();
        $this->assertSame('Improve turnaround', $plan->aim);
        $this->assertSame('2026-07-15', $plan->notice_given_on->toDateString());
        $this->assertDatabaseHas('pcr_notifications', ['user_id' => $staff->id, 'type' => 'development_plan']);

        // Updating it does not create a second one, and the employee can read it.
        $this->actingAs($head)->put(route('forms.development-plan', $ipcr), ['aim' => 'Improve turnaround', 'outcome' => 'On track']);
        $this->assertSame(1, DevelopmentPlan::count());
        $this->actingAs($staff)->get(route('forms.show', $ipcr))->assertInertia(fn ($page) => $page->where('form.development_plan.plan.outcome', 'On track')->where('form.development_plan.can_manage', false));
    }

    public function test_the_review_date_cannot_be_before_the_target_date(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->finalRated(2.0);

        $this->actingAs($head)->put(route('forms.development-plan', $ipcr), ['target_date' => '2026-10-01', 'review_date' => '2026-09-01'])->assertSessionHasErrors('review_date');
    }

    public function test_the_dashboard_tells_the_unit_head_which_plans_are_still_owed(): void
    {
        ['head' => $head, 'ipcr' => $ipcr] = $this->finalRated(2.0);

        $this->actingAs($head)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('team.plans_due', 1));

        DevelopmentPlan::create(['pcr_form_id' => $ipcr->id, 'aim' => 'x']);
        $this->actingAs($head)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('team.plans_due', 0));
    }

    public function test_the_unit_head_keeps_a_journal_by_quarter(): void
    {
        $head = User::factory()->unitHead()->create();
        $staff = User::factory()->create();

        $this->actingAs($head)->post(route('journal.store'), [
            'activity' => 'coaching', 'mechanism' => 'one_on_one', 'held_on' => now()->year.'-02-10', 'ratee_id' => $staff->id, 'remarks' => 'Reviewed backlog',
        ])->assertSessionHasNoErrors();
        $this->actingAs($head)->post(route('journal.store'), ['activity' => 'monitoring', 'mechanism' => 'other', 'mechanism_other' => 'Dashboard review', 'held_on' => now()->year.'-05-02']);

        $entry = CoachingEntry::orderBy('id')->first();
        $this->assertSame(1, $entry->quarter);
        $this->assertSame(2, CoachingEntry::orderByDesc('id')->first()->quarter);

        $this->actingAs($head)->get(route('journal.index'))->assertInertia(fn ($page) => $page->has('entries', 2));
        $this->actingAs($head)->get(route('journal.index', ['quarter' => 2]))->assertInertia(fn ($page) => $page->has('entries', 1)->where('entries.0.activity', 'monitoring'));
    }

    public function test_an_entry_needs_a_valid_activity_a_specified_other_and_a_date_not_in_the_future(): void
    {
        $head = User::factory()->unitHead()->create();

        $this->actingAs($head)->post(route('journal.store'), ['activity' => 'chatting', 'mechanism' => 'one_on_one', 'held_on' => now()->toDateString()])->assertSessionHasErrors('activity');
        $this->actingAs($head)->post(route('journal.store'), ['activity' => 'coaching', 'mechanism' => 'other', 'held_on' => now()->toDateString()])->assertSessionHasErrors('mechanism_other');
        $this->actingAs($head)->post(route('journal.store'), ['activity' => 'coaching', 'mechanism' => 'memo', 'held_on' => now()->addDay()->toDateString()])->assertSessionHasErrors('held_on');
        $this->assertSame(0, CoachingEntry::count());
    }

    public function test_the_journal_is_private_to_its_author_except_that_management_reads_all(): void
    {
        [$a, $b] = User::factory()->unitHead()->count(2)->create();
        $this->actingAs($a)->post(route('journal.store'), ['activity' => 'coaching', 'mechanism' => 'memo', 'held_on' => now()->toDateString()]);
        $entry = CoachingEntry::sole();

        $this->actingAs($b)->get(route('journal.index'))->assertInertia(fn ($page) => $page->has('entries', 0));
        $this->actingAs(User::factory()->management()->create())->get(route('journal.index'))->assertInertia(fn ($page) => $page->has('entries', 1)->where('all', true));
        $this->actingAs($b)->delete(route('journal.destroy', $entry))->assertForbidden();
        $this->actingAs($a)->delete(route('journal.destroy', $entry))->assertSessionHas('status');
        $this->assertSame(0, CoachingEntry::count());
    }

    public function test_staff_have_no_journal(): void
    {
        $this->actingAs(User::factory()->create())->get(route('journal.index'))->assertForbidden();
    }
}
