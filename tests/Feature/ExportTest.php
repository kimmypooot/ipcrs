<?php

namespace Tests\Feature;

use App\Models\PcrForm;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private function form(User $owner): PcrForm
    {
        $this->seed(DatabaseSeeder::class);

        return PcrForm::factory()->create([
            'user_id' => $owner->id,
            'data' => ['core' => [[
                'cpi_label' => 'Process requests', 'measure' => '100% in 3 days', 'accomplishment' => 'Done',
                'rating' => ['quality' => 4, 'efficiency' => 5, 'timeliness' => null, 'average' => 4.5],
            ]], 'support' => [], 'strategic' => [], 'comments' => 'Keep it up'],
        ]);
    }

    public function test_the_form_downloads_as_a_pdf(): void
    {
        $owner = User::factory()->create();
        $form = $this->form($owner);

        $response = $this->actingAs($owner)->get(route('forms.export', [$form, 'pdf']));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_the_form_downloads_as_a_workbook_with_its_rows_and_final_rating(): void
    {
        $owner = User::factory()->create();
        $form = $this->form($owner);

        $response = $this->actingAs($owner)->get(route('forms.export', [$form, 'xlsx']));
        $response->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'ipcrs').'.xlsx';
        file_put_contents($path, $response->getContent());
        $text = collect(IOFactory::load($path)->getActiveSheet()->toArray())->flatten()->filter()->implode(' | ');
        unlink($path);

        $this->assertStringContainsString('INDIVIDUAL PERFORMANCE COMMITMENT AND REVIEW (IPCR)', $text);
        $this->assertStringContainsString('Process requests', $text);
        $this->assertStringContainsString('Core (100%)', $text);
        $this->assertStringContainsString('Final Average Rating: 4.5', $text);
        $this->assertStringContainsString('Keep it up', $text);
    }

    public function test_a_stranger_cannot_download_it(): void
    {
        $form = $this->form(User::factory()->create());

        $this->actingAs(User::factory()->create())->get(route('forms.export', [$form, 'pdf']))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('forms.export', [$form, 'csv']))->assertNotFound();
    }
}
