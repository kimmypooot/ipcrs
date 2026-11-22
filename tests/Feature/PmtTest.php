<?php

namespace Tests\Feature;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Enums\UserRole;
use App\Models\PcrForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

/**
 * The Performance Management Team (CSC MC No. 06, s. 2012). Who is on it is decided in IMIS
 * (admin/committees); here its members can see every form and rating, and change none.
 */
class PmtTest extends TestCase
{
    use BuildsIpcrs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSpms();
    }

    public function test_imis_says_who_is_on_the_pmt_at_each_sign_in(): void
    {
        config(['services.imis.sso_url' => 'http://imis.test/validate', 'services.imis.audience' => 'ipcrs.test']);
        $payload = fn (bool $pmt) => ['success' => true, 'user' => ['id' => 77, 'username' => 'ana', 'fname' => 'Ana', 'lname' => 'Reyes', 'role_code' => 'staff', 'pmt_member' => $pmt]];

        Http::fake(['imis.test/*' => Http::sequence()->push($payload(true))->push($payload(false))]);
        $this->post(route('sso.store'), ['sso_token' => 'abc'])->assertRedirect();
        $this->assertTrue(User::where('imis_user_id', 77)->sole()->pmt_member);

        $this->post(route('logout'));
        $this->post(route('sso.store'), ['sso_token' => 'abc']);
        $this->assertFalse(User::where('imis_user_id', 77)->sole()->pmt_member, 'leaving the committee in IMIS takes effect at the next sign-in');
    }

    public function test_a_pmt_member_reads_every_form_in_every_list(): void
    {
        ['staff' => $staff, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved, ['accomplishment_status' => AccomplishmentStatus::Approved]);
        $pmt = User::factory()->pmt()->create();

        $this->actingAs($pmt)->get(route('forms.show', $ipcr))->assertOk();
        $this->actingAs($pmt)->get(route('forms.print', $ipcr))->assertOk();
        $this->actingAs($pmt)->get(route('forms.history', $ipcr))->assertOk();
        $this->actingAs($pmt)->get(route('forms.export', [$ipcr, 'pdf']))->assertOk();
        $this->actingAs($pmt)->get(route('forms.index', 'monitor'))->assertOk()->assertInertia(fn ($page) => $page->where('forms.total', 2));
        $this->actingAs($pmt)->get(route('forms.report', ['scope' => 'monitor', 'format' => 'xlsx']))->assertOk();

        // Someone who is not on the team still cannot.
        $this->actingAs($staff)->get(route('forms.index', 'monitor'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('forms.show', $ipcr))->assertForbidden();
    }

    public function test_a_pmt_member_sees_every_unit_in_the_summary_of_ratings_even_as_plain_staff(): void
    {
        ['dpcr' => $dpcr, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::Approved, ['accomplishment_status' => AccomplishmentStatus::Approved]);
        $dpcr->update(['data' => ['core' => [$this->row(['rating' => ['quality' => 4, 'efficiency' => null, 'timeliness' => null, 'average' => 4]])]]]);
        $ipcr->update(['data' => ['core' => [$this->row(['rating' => ['quality' => 4, 'efficiency' => null, 'timeliness' => null, 'average' => 4]])]]]);

        $pmt = User::factory()->pmt()->create(['role' => UserRole::Staff]);

        $this->actingAs($pmt)->get(route('reports.ratings'))->assertOk()->assertInertia(fn ($page) => $page
            ->has('summary.units', 1)
            ->where('summary.units.0.rating', 4)
            ->has('summary.units.0.employees', 1));
        $this->actingAs(User::factory()->create())->get(route('reports.ratings'))->assertForbidden();
    }

    public function test_the_pmt_reads_and_changes_nothing(): void
    {
        ['staff' => $staff, 'ipcr' => $ipcr, 'dpcr' => $dpcr] = $this->ipcr(FormStatus::ForApproval);
        $pmt = User::factory()->pmt()->create();

        foreach (['forms.approve', 'forms.return', 'forms.submit', 'forms.commit', 'forms.cascade', 'forms.archive'] as $route) {
            $this->actingAs($pmt)->post(route($route, $ipcr), ['reason' => 'x'])->assertForbidden();
        }

        $this->actingAs($pmt)->get(route('forms.edit', $ipcr))->assertForbidden();
        $this->actingAs($pmt)->put(route('forms.update', $ipcr), ['data' => ['core' => []]])->assertForbidden();
        $this->actingAs($pmt)->post(route('forms.store'), ['kind' => 'DPCR', 'period_name' => 'Annual'])->assertForbidden();
        $this->actingAs($pmt)->post(route('forms.approve', $dpcr))->assertForbidden();
        $this->actingAs($pmt)->get(route('templates.index'))->assertForbidden();
        $this->actingAs($pmt)->get(route('journal.index'))->assertForbidden();
        $this->assertSame(FormStatus::ForApproval, $ipcr->refresh()->status);
        $this->assertInstanceOf(User::class, $staff);
    }

    public function test_the_pmt_is_recognised_in_the_page_everyone_sees(): void
    {
        $pmt = User::factory()->pmt()->create();

        $this->actingAs($pmt)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.user.pmt_member', true)
            ->where('auth.user.role_label', 'Staff · PMT member')
            ->where('auth.permissions', fn ($p) => collect($p)->sort()->values()->all() === ['monitor', 'pmt', 'ratings']));
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.user.pmt_member', false)->where('auth.permissions', []));
    }

    public function test_the_position_in_the_committee_is_shown_not_the_words_pmt_member(): void
    {
        config(['services.imis.sso_url' => 'http://imis.test/validate', 'services.imis.audience' => 'ipcrs.test']);
        Http::fake(['imis.test/*' => Http::response(['success' => true, 'user' => [
            'id' => 88, 'username' => 'cbsoledad', 'fname' => 'C', 'lname' => 'Soledad', 'role_code' => 'staff', 'pmt_member' => true, 'pmt_position' => '  Secretariat, Alternate ',
        ]])]);

        $this->post(route('sso.store'), ['sso_token' => 'abc'])->assertRedirect();

        $user = User::where('imis_user_id', 88)->sole();
        $this->assertSame('Secretariat, Alternate', $user->pmt_position);

        $this->actingAs($user)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('auth.user.role_label', 'Staff · Secretariat, Alternate')
            ->where('auth.user.pmt_position', 'Secretariat, Alternate'));
    }

    public function test_a_position_is_not_kept_for_someone_who_is_no_longer_on_the_team(): void
    {
        $user = User::factory()->create(['imis_user_id' => 9, 'pmt_member' => true, 'pmt_position' => 'Chairperson']);
        config(['services.imis.employees_url' => 'http://imis.test/employees', 'services.imis.employees_token' => 't']);
        Http::fake(['imis.test/*' => Http::response(['data' => [['id' => 9, 'name' => $user->name, 'username' => 'u', 'position' => $user->position, 'office_name' => $user->office, 'office_code' => $user->office_code, 'photo_url' => null, 'in_pmt' => false, 'pmt_position' => null]]])]);

        $this->artisan('ipcrs:sync-people')->assertSuccessful();

        $user->refresh();
        $this->assertFalse($user->pmt_member);
        $this->assertNull($user->pmt_position);
        $this->assertNull($user->pmtPosition());
    }

    public function test_the_daily_sync_keeps_the_flag_current(): void
    {
        config(['services.imis.employees_url' => 'http://imis.test/employees', 'services.imis.employees_token' => 't']);
        $user = User::factory()->create(['imis_user_id' => 9, 'pmt_member' => false]);
        Http::fake(['imis.test/*' => Http::response(['data' => [['id' => 9, 'name' => $user->name, 'username' => 'u', 'position' => $user->position, 'office_name' => $user->office, 'office_code' => $user->office_code, 'photo_url' => null, 'in_pmt' => true, 'pmt_position' => 'Chairperson']]])]);

        $this->artisan('ipcrs:sync-people')->assertSuccessful();

        $this->assertTrue($user->refresh()->pmt_member);
        $this->assertSame('Chairperson', $user->pmt_position);
        $this->assertSame(FormKind::Ipcr->value, 'IPCR');
        $this->assertInstanceOf(PcrForm::class, new PcrForm);
    }
}
