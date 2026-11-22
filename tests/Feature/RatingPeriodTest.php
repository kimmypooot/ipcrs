<?php

namespace Tests\Feature;

use App\Enums\FormKind;
use App\Models\PcrForm;
use App\Models\User;
use Database\Factories\PcrFormFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

/**
 * CSC MC No. 06, s. 2012, Part 2 II: evaluation is semi-annual; a custom period must be at least
 * ninety (90) calendar days and not longer than one (1) calendar year.
 */
class RatingPeriodTest extends TestCase
{
    use BuildsIpcrs, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedSpms();
        PcrFormFactory::templateFor(FormKind::Dpcr);
    }

    private function create(array $period): TestResponse
    {
        return $this->actingAs(User::factory()->unitHead()->create())
            ->post(route('forms.store'), ['kind' => 'DPCR', 'period_name' => 'Custom', ...$period]);
    }

    public function test_a_custom_period_must_be_at_least_ninety_days(): void
    {
        $this->create(['period_start' => '2026-01-01', 'period_end' => '2026-03-01'])->assertSessionHasErrors('period_end');
        $this->assertSame(0, PcrForm::count());

        $this->create(['period_start' => '2026-01-01', 'period_end' => '2026-03-31'])->assertSessionHasNoErrors();
        $this->assertSame(1, PcrForm::count());
    }

    public function test_a_custom_period_is_not_longer_than_a_year(): void
    {
        $this->create(['period_start' => '2026-01-01', 'period_end' => '2027-01-31'])->assertSessionHasErrors('period_end');
        $this->create(['period_start' => '2026-01-01', 'period_end' => '2026-12-31'])->assertSessionHasNoErrors();
    }

    public function test_the_standard_semesters_and_the_year_are_always_fine(): void
    {
        $head = User::factory()->unitHead()->create();

        foreach (['1st Semester', '2nd Semester', 'Annual'] as $period) {
            $this->actingAs($head)->post(route('forms.store'), ['kind' => 'DPCR', 'period_name' => $period])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, PcrForm::count());
    }

    public function test_copying_into_a_too_short_period_is_refused_too(): void
    {
        $head = User::factory()->unitHead()->create();
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->create(['user_id' => $head->id]);

        $this->actingAs($head)->post(route('forms.copy', $dpcr), ['mode' => 'target', 'period_name' => 'Custom', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31'])
            ->assertSessionHasErrors('period_end');
    }
}
