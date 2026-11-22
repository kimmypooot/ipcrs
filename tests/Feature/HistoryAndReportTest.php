<?php

namespace Tests\Feature;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\Signatory;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class HistoryAndReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_history_shows_the_form_as_it_was_at_each_step(): void
    {
        $head = User::factory()->unitHead()->create();
        $staff = User::factory()->create();
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Cascaded)->create(['user_id' => $head->id]);
        $ipcr = PcrForm::factory()->create([
            'user_id' => $staff->id, 'cascaded_from' => $dpcr->id,
            'data' => ['core' => [['cpi_label' => 'Output', 'measure' => 'First wording']], 'support' => [], 'strategic' => []],
        ]);

        $director = User::factory()->management()->create();
        $ipcr->update(['office_head_id' => Signatory::snapshotOf($director)->id]);

        $this->actingAs($staff)->post(route('forms.commit', $ipcr));
        $this->actingAs($head)->post(route('forms.submit', $ipcr));
        $this->actingAs($director)->post(route('forms.return', $ipcr), ['reason' => 'Reword it']);
        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => ['core' => [['cpi_label' => 'Output', 'measure' => 'Second wording']]]]);

        $this->actingAs($staff)->get(route('forms.history', $ipcr))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Forms/History')
                ->has('revisions', 3)
                ->where('revisions.0.event', 'returned')
                ->where('snapshot.data.core.0.measure', 'First wording'));

        $first = $ipcr->revisions()->where('event', 'submitted')->value('id');
        $this->actingAs($staff)->get(route('forms.history', [$ipcr, 'revision' => $first]))
            ->assertInertia(fn ($page) => $page->where('selected', $first)->where('snapshot.data.core.0.measure', 'First wording'));

        $this->actingAs(User::factory()->create())->get(route('forms.history', $ipcr))->assertForbidden();
    }

    public function test_the_report_zips_what_the_list_shows(): void
    {
        $staff = User::factory()->create();
        PcrForm::factory()->count(2)->create(['user_id' => $staff->id, 'data' => ['core' => [['cpi_label' => 'a', 'measure' => 'b']]]]);
        PcrForm::factory()->create(['data' => ['core' => [['cpi_label' => 'someone else', 'measure' => 'x']]]]);

        $response = $this->actingAs($staff)->get(route('forms.report', ['scope' => 'mine', 'format' => 'xlsx']));
        $response->assertOk()->assertDownload();

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $this->assertSame(2, $zip->numFiles);
        $this->assertStringEndsWith('.xlsx', $zip->getNameIndex(0));
        $zip->close();
    }

    public function test_the_report_follows_the_lists_permissions_and_filters(): void
    {
        $staff = User::factory()->create();
        PcrForm::factory()->create(['user_id' => $staff->id]);

        $this->actingAs($staff)->get(route('forms.report', ['scope' => 'monitor', 'format' => 'pdf']))->assertForbidden();
        $this->actingAs($staff)->get(route('forms.report', ['scope' => 'mine', 'format' => 'csv']))->assertSessionHasErrors('format');
        $this->actingAs($staff)->get(route('forms.report', ['scope' => 'mine', 'format' => 'pdf', 'status' => 'approved']))->assertSessionHas('error');
    }
}
