<?php

namespace App\Support\Pcr;

use App\Models\FormFunction;
use Throwable;

/**
 * Fills in the template's calculated sub-fields (the rating `average`) on every
 * row, so the figures that are stored and printed are the server's, whatever
 * the browser showed. A formula that cannot be evaluated falls back to the plain
 * average of the Q / E / T scores that are filled in.
 */
class Computed
{
    /**
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $data  The form's content, keyed by function.
     * @return array<string, mixed>
     */
    public static function apply(array $schema, array $data): array
    {
        $data = self::headers($schema, $data);
        $groups = self::calculatedGroups($schema);
        if ($groups === []) {
            return $data;
        }

        foreach (FormFunction::activeKeys() as $section) {
            foreach ($data[$section] ?? [] as $i => $row) {
                if (! is_array($row)) {
                    continue;
                }

                foreach ($groups as $groupKey => $subFields) {
                    if (! isset($row[$groupKey]) || ! is_array($row[$groupKey])) {
                        continue;
                    }

                    foreach ($subFields as $subKey => $formula) {
                        $row[$groupKey][$subKey] = self::evaluate($formula, $row, $groupKey);
                    }
                }

                $data[$section][$i] = $row;
            }
        }

        return $data;
    }

    /**
     * A calculated header field is worked out from the form's content as a whole.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function headers(array $schema, array $data): array
    {
        foreach ($schema['header_fields'] ?? [] as $header) {
            if (($header['data_type'] ?? null) !== 'calculated' || trim((string) ($header['formula'] ?? '')) === '') {
                continue;
            }

            try {
                $value = FormulaEvaluator::execute($header['formula'], $data);
                $data[$header['field_key']] = is_numeric($value) ? round((float) $value, 3) : ($value === '' ? null : $value);
            } catch (Throwable) {
                $data[$header['field_key']] = null;
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function evaluate(?string $formula, array $row, string $groupKey): int|float|string|null
    {
        if ($formula !== null && trim($formula) !== '') {
            try {
                $value = FormulaEvaluator::execute($formula, $row);

                if (is_numeric($value)) {
                    return round((float) $value, 3);
                }

                if ($value === null || $value === '') {
                    return null;
                }
            } catch (Throwable) {
                // Fall through to the plain average.
            }
        }

        $average = Rating::rowAverage($row[$groupKey]);

        return $average === null ? null : round($average, 3);
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, array<string, ?string>> group key => [calculated sub-field key => formula]
     */
    private static function calculatedGroups(array $schema): array
    {
        $groups = [];

        foreach ($schema['fields'] ?? [] as $field) {
            if (($field['data_type'] ?? null) !== 'field_group') {
                continue;
            }

            foreach ($field['sub_fields'] ?? [] as $sub) {
                if (($sub['data_type'] ?? null) === 'calculated') {
                    $groups[$field['field_key']][$sub['field_key']] = $sub['formula'] ?? null;
                }
            }
        }

        return $groups;
    }
}
