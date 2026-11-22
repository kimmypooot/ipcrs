<?php

namespace App\Support\Pcr;

use App\Models\FormFunction;

/**
 * How much each function (core, support, strategic) weighs in a final rating.
 *
 * A function with `locked_weights` takes the share set for the number of
 * active functions (the largest count not above it); the functions without one
 * split what is left equally. The shares are then scaled to total 1.
 */
class Weights
{
    /**
     * @param  iterable<FormFunction>|null  $functions  Defaults to the active ones.
     * @return array<string, float> key => share of the whole (0..1)
     */
    public static function distribution(?iterable $functions = null): array
    {
        $functions = collect($functions ?? FormFunction::query()->active()->get());

        if ($functions->isEmpty()) {
            return [];
        }

        $count = $functions->count();
        $shares = [];
        $flexible = [];

        foreach ($functions as $function) {
            $locked = self::lockedShare($function, $count);

            if ($locked === null) {
                $flexible[] = $function->key;
            } else {
                $shares[$function->key] = $locked;
            }
        }

        if ($flexible !== []) {
            $each = max(0.0, 1.0 - array_sum($shares)) / count($flexible);

            foreach ($flexible as $key) {
                $shares[$key] = $each;
            }
        }

        $total = array_sum($shares);

        if ($total > 0 && abs($total - 1.0) > 0.0001) {
            $shares = array_map(fn (float $share) => round($share / $total, 4), $shares);
        }

        return $shares;
    }

    private static function lockedShare(FormFunction $function, int $activeCount): ?float
    {
        $locked = $function->locked_weights;

        if (empty($locked)) {
            return null;
        }

        $counts = array_map('intval', array_keys($locked));
        rsort($counts);

        foreach ($counts as $count) {
            if ($activeCount >= $count) {
                return (float) $locked[(string) $count];
            }
        }

        return null;
    }
}
