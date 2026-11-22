<?php

namespace App\Support\Pcr;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\UserRole;
use App\Models\FormFunction;
use App\Models\PcrForm;
use App\Models\User;

/**
 * The Summary List of Individual Performance Ratings (CSC MC No. 06, s. 2012, Annex E): for each
 * division or field office, its own rating and the final rating of every employee whose IPCR was
 * approved, with their average. "The average of all individual performance assessments shall not go
 * higher than the collective performance assessment of the Office", so a unit whose staff average is
 * above its own rating is flagged for the Head of Office and the HRMO to look at.
 */
class RatingSummary
{
    /** A rating is a figure to three places; this much difference is rounding, not a breach. */
    private const TOLERANCE = 0.0005;

    /**
     * @return array{year: int, units: list<array<string, mixed>>, average: ?float, adjectival: ?string, unrated: int}
     */
    public static function build(User $viewer, int $year): array
    {
        $parents = PcrForm::query()
            ->ofKind(FormKind::Dpcr, FormKind::Fopcr)
            ->whereYear('period_start', $year)
            ->when(! $viewer->atLeast(UserRole::Management) && ! $viewer->isPmt(), fn ($q) => $q->where('user_id', $viewer->id))
            ->with(['template.type', 'version', 'owner', 'children.owner', 'children.template.type', 'children.version'])
            ->get()
            ->sortBy(fn (PcrForm $f) => $f->owner->office.'|'.$f->owner->name);

        $units = [];
        $unrated = 0;

        foreach ($parents as $parent) {
            $employees = [];

            foreach ($parent->children as $child) {
                if ($child->accomplishment_status !== AccomplishmentStatus::Approved) {
                    $unrated++;

                    continue;
                }

                $rating = self::formAverage($child);
                $employees[] = [
                    'id' => $child->id,
                    'name' => $child->owner->name,
                    'position' => $child->owner->position,
                    'photo_url' => $child->owner->photo_url,
                    'rating' => $rating,
                    'adjectival' => Rating::adjectival($rating),
                ];
            }

            $rated = array_values(array_filter(array_column($employees, 'rating'), fn ($r) => $r !== null));
            $average = $rated === [] ? null : round(array_sum($rated) / count($rated), 3);
            $unitRating = self::formAverage($parent);

            $units[] = [
                'id' => $parent->id,
                'kind' => $parent->kind()->value,
                'name' => $parent->owner->office ?: $parent->owner->name,
                'head' => $parent->owner->name,
                'rating' => $unitRating,
                'adjectival' => Rating::adjectival($unitRating),
                'employees' => $employees,
                'average' => $average,
                'average_adjectival' => Rating::adjectival($average),
                // Staff average above the unit's own rating: the rule the summary exists to check.
                'exceeds' => $average !== null && $unitRating !== null && $average > $unitRating + self::TOLERANCE,
            ];
        }

        $unitRatings = array_values(array_filter(array_column($units, 'rating'), fn ($r) => $r !== null));
        $overall = $unitRatings === [] ? null : round(array_sum($unitRatings) / count($unitRatings), 3);

        return ['year' => $year, 'units' => $units, 'average' => $overall, 'adjectival' => Rating::adjectival($overall), 'unrated' => $unrated];
    }

    /**
     * A form's final average rating, weighing the functions that have rows (all of them when none has),
     * as the printed form does.
     */
    public static function formAverage(PcrForm $form): ?float
    {
        $data = $form->data ?? [];
        $functions = FormFunction::query()->active()->get();
        $used = $functions->filter(fn ($f) => ! empty($data[$f->key] ?? []));

        return Rating::finalAverage($data, $form->schema(), Weights::distribution($used->isEmpty() ? $functions : $used));
    }
}
