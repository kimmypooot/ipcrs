<?php

namespace App\Support\Pcr;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The rating period (CSC MC No. 06, s. 2012, Part 2 II): evaluation is semi-annual, but a shorter or
 * longer period is allowed if it is at least ninety (90) calendar days and not longer than one (1) calendar year.
 */
class Period
{
    public const MIN_DAYS = 90;

    public const MAX_DAYS = 366;

    /**
     * @throws ValidationException when a custom period is shorter than 90 days or longer than a year
     */
    public static function validate(?string $periodName, ?string $start, ?string $end): void
    {
        if ($periodName !== 'Custom' || $start === null || $end === null) {
            return;
        }

        $days = Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1;

        if ($days < self::MIN_DAYS) {
            throw ValidationException::withMessages(['period_end' => 'A rating period is at least 90 calendar days (three months). This one is '.$days.'.']);
        }

        if ($days > self::MAX_DAYS) {
            throw ValidationException::withMessages(['period_end' => 'A rating period is not longer than one calendar year. This one is '.$days.' days.']);
        }
    }
}
