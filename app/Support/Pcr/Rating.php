<?php

namespace App\Support\Pcr;

/**
 * Rating arithmetic for a form. A row's rating is a group of quality /
 * efficiency / timeliness scores; its average is over whichever of the three
 * are filled in (the template's `average` formula may refine it).
 */
class Rating
{
    /**
     * @param  array<string, mixed>  $scores  quality, efficiency, timeliness
     */
    public static function rowAverage(array $scores): ?float
    {
        $values = [];

        foreach (['quality', 'efficiency', 'timeliness'] as $key) {
            $value = $scores[$key] ?? null;

            if ($value !== null && $value !== '' && is_numeric($value)) {
                $values[] = (float) $value;
            }
        }

        return $values === [] ? null : array_sum($values) / count($values);
    }

    /**
     * Each row's rating averages in a section, for every rating field group in the schema.
     *
     * @param  array<int, mixed>  $rows
     * @param  list<string>  $ratingKeys
     * @return list<float>
     */
    public static function sectionRatings(array $rows, array $ratingKeys): array
    {
        $ratings = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            foreach ($ratingKeys as $key) {
                if (! isset($row[$key]) || ! is_array($row[$key])) {
                    continue;
                }

                $average = $row[$key]['average'] ?? null;
                $average = ($average === null || $average === '') ? self::rowAverage($row[$key]) : $average;

                if ($average !== null && is_numeric($average)) {
                    $ratings[] = (float) $average;
                }
            }
        }

        return $ratings;
    }

    /**
     * The final average rating. With a distribution, each function's rows are
     * averaged and combined by weight (a function with no rated rows is left
     * out and the rest re-weighted); without one, every rated row counts equally.
     *
     * @param  array<string, mixed>  $data  The form's content, keyed by function.
     * @param  array<string, mixed>  $schema
     * @param  array<string, float>  $distribution
     */
    public static function finalAverage(array $data, array $schema, array $distribution = []): ?float
    {
        $ratingKeys = self::ratingKeys($schema);

        if ($ratingKeys === []) {
            return null;
        }

        if ($distribution === []) {
            $all = [];

            foreach ($data as $rows) {
                if (is_array($rows)) {
                    $all = [...$all, ...self::sectionRatings($rows, $ratingKeys)];
                }
            }

            return $all === [] ? null : round(array_sum($all) / count($all), 3);
        }

        $weighted = 0.0;
        $weightTotal = 0.0;

        foreach ($distribution as $key => $weight) {
            $ratings = self::sectionRatings(is_array($data[$key] ?? null) ? $data[$key] : [], $ratingKeys);

            if ($ratings === []) {
                continue;
            }

            $weighted += (array_sum($ratings) / count($ratings)) * $weight;
            $weightTotal += $weight;
        }

        return $weightTotal > 0 ? round($weighted / $weightTotal, 3) : null;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public static function ratingKeys(array $schema): array
    {
        return collect($schema['fields'] ?? [])
            ->pluck('field_key')
            ->filter(fn ($key) => is_string($key) && str_starts_with($key, 'rating'))
            ->values()
            ->all();
    }

    /** CSC adjectival rating for a 1-5 average. */
    public static function adjectival(?float $average): ?string
    {
        return match (true) {
            $average === null => null,
            $average >= 4.5 => 'Outstanding',
            $average >= 3.5 => 'Very Satisfactory',
            $average >= 2.5 => 'Satisfactory',
            $average >= 1.5 => 'Unsatisfactory',
            default => 'Poor',
        };
    }
}
