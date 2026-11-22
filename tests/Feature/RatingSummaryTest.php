<?php

namespace Tests\Feature;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\PcrForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsIpcrs;
use Tests\TestCase;

/**
 * The Summary List of Individual Performance Ratings (CSC MC No. 06, s. 2012, Annex E).
 */
class RatingSummaryTest extends TestCase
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
    private function rated(float $average): array
    {
        return ['core' => [$this->row(['rating' => ['quality' => $average, 'efficiency' => null, 'timeliness' => null, 'average' => $average]])], 'support' => [], 'strategic' => []];
    }

    private function unit(User $head, float $unitRating, array $staffRatings, string $office = 'Planning Division'): PcrForm
    {
        $head->update(['office' => $office]);
        $dpcr = PcrForm::factory()->ofKind(FormKind::Dpcr)->status(FormStatus::Cascaded)->create(['user_id' => $head->id, 'data' => $this->rated($unitRating)]);

        foreach ($staffRatings as $rating) {
            PcrForm::factory()->ofKind(FormKind::Ipcr)->status(FormStatus::Approved)->create([
                'user_id' => User::factory()->create()->id, 'cascaded_from' => $dpcr->id,
                'accomplishment_status' => $rating === null ? AccomplishmentStatus::Draft : AccomplishmentStatus::Approved,
                'data' => $this->rated($rating ?? 0),
            ]);
        }

        return $dpcr;
    }

    public function test_it_lists_each_units_rating_its_employees_and_their_average(): void
    {
        $head = User::factory()->unitHead()->create();
        $this->unit($head, 4, [4, 5, 3, 4, 4]);

        $this->actingAs($head)->get(route('reports.ratings'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('summary.units.0.rating', 4)
            ->where('summary.units.0.adjectival', 'Very Satisfactory')
            ->has('summary.units.0.employees', 5)
            ->where('summary.units.0.average', 4)
            ->where('summary.units.0.exceeds', false)
            ->where('summary.average', 4));
    }

    public function test_it_flags_a_unit_whose_staff_average_is_higher_than_its_own_rating(): void
    {
        $head = User::factory()->unitHead()->create();
        $this->unit($head, 3, [4, 5, 4]);

        $this->actingAs($head)->get(route('reports.ratings'))->assertInertia(fn ($page) => $page
            ->where('summary.units.0.exceeds', true)
            ->where('summary.units.0.average', fn ($average) => abs($average - 4.333) < 0.001));
    }

    public function test_the_same_average_is_not_flagged_and_only_approved_final_ratings_count(): void
    {
        $head = User::factory()->unitHead()->create();
        $this->unit($head, 4, [4, 4, null]);

        $this->actingAs($head)->get(route('reports.ratings'))->assertInertia(fn ($page) => $page
            ->has('summary.units.0.employees', 2)
            ->where('summary.units.0.exceeds', false)
            ->where('summary.unrated', 1));
    }

    public function test_a_unit_head_sees_only_their_own_unit_and_management_sees_every_one(): void
    {
        [$a, $b] = User::factory()->unitHead()->count(2)->create();
        $this->unit($a, 4, [4], 'Division A');
        $this->unit($b, 5, [5], 'Division B');

        $this->actingAs($a)->get(route('reports.ratings'))->assertInertia(fn ($page) => $page->has('summary.units', 1)->where('summary.units.0.name', 'Division A'));
        $this->actingAs(User::factory()->management()->create())->get(route('reports.ratings'))
            ->assertInertia(fn ($page) => $page->has('summary.units', 2)->where('summary.average', 4.5)->where('summary.adjectival', 'Outstanding'));
    }

    public function test_staff_cannot_open_the_summary(): void
    {
        $this->actingAs(User::factory()->create())->get(route('reports.ratings'))->assertForbidden();
    }

    public function test_it_is_by_year(): void
    {
        $head = User::factory()->unitHead()->create();
        $this->unit($head, 4, [4]);

        $this->actingAs($head)->get(route('reports.ratings', ['year' => now()->year - 1]))->assertInertia(fn ($page) => $page->has('summary.units', 0));
    }
}
