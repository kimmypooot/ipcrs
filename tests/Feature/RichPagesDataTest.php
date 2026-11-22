<?php

namespace Tests\Feature;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\User;
use App\Support\Pcr\Workflow;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RichPagesDataTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_lists_report_counts_for_the_filter_chips_ignoring_their_own_filter(): void
    {
        $staff = User::factory()->create();
        PcrForm::factory()->status(FormStatus::Draft)->count(2)->create(['user_id' => $staff->id]);
        PcrForm::factory()->status(FormStatus::Approved)->create(['user_id' => $staff->id]);
        PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Draft)->create(['user_id' => $staff->id]);

        $this->actingAs($staff)->get(route('forms.index', ['scope' => 'mine', 'status' => 'draft']))
            ->assertInertia(fn ($page) => $page
                ->where('statusCounts', ['draft' => 3, 'approved' => 1])
                ->where('kindCounts', ['IPCR' => 2, 'DPCR' => 1])
                ->has('forms.data', 3));
    }

    public function test_list_rows_carry_their_size_and_accomplishment_state(): void
    {
        $staff = User::factory()->create();
        PcrForm::factory()->status(FormStatus::Approved)->create([
            'user_id' => $staff->id, 'accomplishment_status' => AccomplishmentStatus::ForApproval,
            'data' => ['core' => [['a' => 1], ['a' => 2]], 'support' => [['a' => 3]], 'strategic' => []],
        ]);

        $this->actingAs($staff)->get(route('forms.index', 'mine'))->assertInertia(fn ($page) => $page
            ->where('forms.data.0.rows', 3)
            ->where('forms.data.0.accomplishment_status', 'for_approval')
            ->where('forms.data.0.accomplishment_label', 'For approval'));
    }

    public function test_the_form_page_breaks_the_rating_down_by_function(): void
    {
        $staff = User::factory()->create();
        $form = PcrForm::factory()->create([
            'user_id' => $staff->id,
            'data' => ['core' => [['rating' => ['quality' => 4, 'efficiency' => 4, 'timeliness' => null, 'average' => 4]]], 'support' => [['rating' => ['quality' => 2, 'efficiency' => null, 'timeliness' => null, 'average' => 2]]], 'strategic' => []],
        ]);

        $this->actingAs($staff)->get(route('forms.show', $form))->assertInertia(fn ($page) => $page
            ->where('form.rating.by_function.0.key', 'core')
            ->where('form.rating.by_function.0.average', 4)
            ->where('form.rating.by_function.1.average', 2)
            ->where('form.rating.by_function.2.rows', 0));
    }

    public function test_the_dashboard_shows_my_current_ipcr_my_activity_and_my_team(): void
    {
        $head = User::factory()->unitHead()->create();
        $staff = User::factory()->create();
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Cascaded)->create(['user_id' => $head->id]);
        $ipcr = PcrForm::factory()->status(FormStatus::Approved)->create(['user_id' => $staff->id, 'cascaded_from' => $dpcr->id]);
        PcrForm::factory()->status(FormStatus::Draft)->create(['cascaded_from' => $dpcr->id]);
        $this->travelTo(now()->addMinute());
        app(Workflow::class)->notify($ipcr, $staff->id, 'approved', 'Your IPCR has been approved.');

        $this->actingAs($staff)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('current.id', $ipcr->id)
            ->where('current.status', 'approved')
            ->where('activity.0.message', 'Your IPCR has been approved.')
            ->where('team', null));

        $this->actingAs($head)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('team.people', 2)
            ->where('team.plans', ['draft' => 1, 'approved' => 1])
            ->where('team.completion', 50));
    }

    public function test_the_notifications_page_can_show_only_unread_ones(): void
    {
        $staff = User::factory()->create();
        $form = PcrForm::factory()->create(['user_id' => $staff->id]);
        $workflow = app(Workflow::class);
        $workflow->notify($form, $staff->id, 'submitted', 'One')->update(['read_at' => now()]);
        $workflow->notify($form, $staff->id, 'approved', 'Two');

        $this->actingAs($staff)->get(route('notifications.index'))->assertInertia(fn ($page) => $page->has('notifications.data', 2)->where('unreadCount', 1));
        $this->actingAs($staff)->get(route('notifications.index', ['unread' => 1]))
            ->assertInertia(fn ($page) => $page->has('notifications.data', 1)->where('notifications.data.0.message', 'Two')->where('unreadOnly', true));
    }
}
