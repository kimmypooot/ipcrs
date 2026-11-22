<?php

namespace Tests\Feature;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

class CopyAndSuggestionTest extends TestCase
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
    private function filledRow(): array
    {
        return [
            'cpi_label' => 'Output', 'measure' => '100% processed', 'accomplishment' => 'Done all', 'cascade_users' => [5],
            'rating' => ['quality' => 5, 'efficiency' => 4, 'timeliness' => null, 'average' => 4.5],
            '__locked_from_parent' => true, '__origin_row_ref' => '1:core:0', '__origin_form_id' => 1,
        ];
    }

    public function test_copying_targets_keeps_the_targets_and_empties_the_accomplishments(): void
    {
        $head = User::factory()->unitHead()->create();
        $source = PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Approved)->create([
            'user_id' => $head->id,
            'data' => ['core' => [$this->filledRow()], 'comments' => 'Great', 'approval' => ['comments' => 'ok']],
        ]);

        $this->actingAs($head)->post(route('forms.copy', $source), ['mode' => 'target', 'period_name' => '2nd Semester'])->assertRedirect();

        $copy = PcrForm::where('id', '!=', $source->id)->sole();
        $row = $copy->data['core'][0];

        $this->assertSame(FormKind::Dpcr, $copy->kind());
        $this->assertSame(FormStatus::Draft, $copy->status);
        $this->assertSame($head->id, $copy->user_id);
        $this->assertNull($copy->cascaded_from);
        $this->assertSame('100% processed', $row['measure']);
        $this->assertSame('', $row['accomplishment']);
        $this->assertNull($row['rating']['quality']);
        $this->assertArrayNotHasKey('cascade_users', $row);
        $this->assertArrayNotHasKey('__origin_row_ref', $row);
        $this->assertArrayNotHasKey('approval', $copy->data);
        $this->assertSame('', $copy->data['comments']);
        $this->assertSame(now()->year.'-07-01', $copy->period_start->toDateString());
    }

    public function test_copying_everything_keeps_the_accomplishments_too(): void
    {
        $head = User::factory()->unitHead()->create();
        $source = PcrForm::factory()->ofKind(FormKind::Dpcr)->create(['user_id' => $head->id, 'data' => ['core' => [$this->filledRow()], 'comments' => 'Great']]);

        $this->actingAs($head)->post(route('forms.copy', $source), ['mode' => 'accomplishment', 'period_name' => 'Annual']);

        $copy = PcrForm::where('id', '!=', $source->id)->sole();
        $this->assertSame('Done all', $copy->data['core'][0]['accomplishment']);
        $this->assertSame('Great', $copy->data['comments']);
    }

    public function test_an_ipcr_cannot_be_copied_because_nobody_creates_one_directly(): void
    {
        ['head' => $head, 'staff' => $staff, 'ipcr' => $ipcr] = $this->ipcr();

        $this->actingAs($head)->post(route('forms.copy', $ipcr), ['mode' => 'target', 'period_name' => 'Annual'])->assertForbidden();
        $this->actingAs($staff)->post(route('forms.copy', $ipcr), ['mode' => 'target', 'period_name' => 'Annual'])->assertForbidden();
    }

    public function test_only_forms_you_can_read_and_kinds_you_may_make_can_be_copied(): void
    {
        $head = User::factory()->unitHead()->create();
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->create(['user_id' => $head->id]);

        $this->actingAs(User::factory()->unitHead()->create())->post(route('forms.copy', $dpcr), ['mode' => 'target', 'period_name' => 'Annual'])->assertForbidden();
        $this->actingAs(User::factory()->management()->create())->post(route('forms.copy', $dpcr), ['mode' => 'target', 'period_name' => 'Annual'])->assertRedirect();
        $this->actingAs(User::factory()->create())->post(route('forms.copy', $dpcr), ['mode' => 'target', 'period_name' => 'Annual'])->assertForbidden();
    }

    public function test_the_head_of_office_leaves_notes_the_unit_head_sees_until_the_plan_is_resubmitted(): void
    {
        ['head' => $head, 'staff' => $staff, 'director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::ForApproval, [
            'data' => ['core' => [['cpi_label' => 'Output', 'measure' => 'x']], 'support' => [], 'strategic' => [], 'signoffs' => ['commit' => ['by' => 1, 'at' => '2026-01-02 08:00:00']]],
        ]);

        $this->actingAs($staff)->post(route('forms.suggest', $ipcr), ['section' => 'core', 'index' => 0, 'text' => 'No'])->assertForbidden();
        $this->actingAs($head)->post(route('forms.suggest', $ipcr), ['section' => 'core', 'index' => 0, 'text' => 'No'])->assertForbidden();

        $this->actingAs($director)->post(route('forms.suggest', $ipcr), ['section' => 'core', 'index' => 0, 'text' => 'Cite the evidence'])->assertSessionHasNoErrors();
        $this->assertSame('Cite the evidence', $ipcr->refresh()->data['suggestions']['core'][0]['text']);

        $this->actingAs($director)->post(route('forms.suggest', $ipcr), ['section' => 'core', 'index' => 7, 'text' => 'Ghost row'])->assertSessionHas('error');

        $this->actingAs($director)->post(route('forms.return', $ipcr), ['reason' => 'See notes']);
        $this->assertSame(FormStatus::Returned, $ipcr->refresh()->status);
        $this->assertArrayHasKey('suggestions', $ipcr->data, 'the unit head still sees the notes after the return');

        // They survive the supervisor's own edits, and go when the plan is submitted again.
        $this->actingAs($head)->put(route('forms.update', $ipcr), ['data' => ['core' => [['cpi_label' => 'Output', 'measure' => 'x']]]]);
        $this->assertArrayHasKey('suggestions', $ipcr->refresh()->data);

        $this->actingAs($staff)->post(route('forms.commit', $ipcr));
        $this->actingAs($head)->post(route('forms.submit', $ipcr))->assertSessionHas('status');
        $this->assertArrayNotHasKey('suggestions', $ipcr->refresh()->data);
    }

    public function test_a_note_can_be_removed_by_saving_it_empty(): void
    {
        ['director' => $director, 'ipcr' => $ipcr] = $this->ipcr(FormStatus::ForApproval);

        $this->actingAs($director)->post(route('forms.suggest', $ipcr), ['section' => 'core', 'index' => 0, 'text' => 'Note']);
        $this->actingAs($director)->post(route('forms.suggest', $ipcr), ['section' => 'core', 'index' => 0, 'text' => '']);

        $this->assertArrayNotHasKey(0, $ipcr->refresh()->data['suggestions']['core'] ?? []);
    }
}
