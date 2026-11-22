<?php

namespace App\Support\Pcr;

use App\Models\FormFunction;
use App\Models\FormTemplate;
use RuntimeException;

/**
 * Edits a template's `schema` (its columns). Every method saves the template;
 * forms already past draft are frozen to a version and are not affected.
 */
class Schema
{
    public const DATA_TYPES = ['text', 'string', 'int', 'float', 'tuple', 'datetime', 'field_group', 'calculated'];

    public const ENTRY_TYPES = ['target', 'accomplishment', 'target & accomplishment'];

    /**
     * Adds a column, or changes the one at `$index` (its key and, for a group, its sub-fields stay).
     *
     * @param  array<string, mixed>  $input
     */
    public static function saveField(FormTemplate $template, array $input, ?int $index = null): void
    {
        $schema = $template->schema;
        $field = self::definition($input, topLevel: true);

        if ($index !== null) {
            $existing = $schema['fields'][$index] ?? throw new RuntimeException('That column no longer exists.');
            $field['field_key'] = $existing['field_key'];

            if (($existing['data_type'] ?? null) === 'field_group' && $field['data_type'] === 'field_group') {
                $field['sub_fields'] = $existing['sub_fields'] ?? [];
            }

            $schema['fields'][$index] = $field;
        } else {
            if (collect($schema['fields'] ?? [])->contains('field_key', $field['field_key'])) {
                throw new RuntimeException("There is already a column with the key {$field['field_key']}.");
            }

            $schema['fields'][] = $field;
        }

        self::persist($template, $schema);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function saveSubField(FormTemplate $template, string $parentKey, array $input, ?int $index = null): void
    {
        $schema = $template->schema;
        $sub = self::definition($input, topLevel: false);
        $found = false;

        foreach ($schema['fields'] as &$field) {
            if ($field['field_key'] !== $parentKey || ($field['data_type'] ?? null) !== 'field_group') {
                continue;
            }

            if ($index !== null) {
                $sub['field_key'] = $field['sub_fields'][$index]['field_key'] ?? $sub['field_key'];
                $field['sub_fields'][$index] = $sub;
            } else {
                $field['sub_fields'][] = $sub;
            }

            $found = true;
        }
        unset($field);

        if (! $found) {
            throw new RuntimeException("The group {$parentKey} was not found.");
        }

        self::persist($template, $schema);
    }

    /** The types a header field can have (a group makes no sense for one value). */
    public const HEADER_TYPES = ['text', 'string', 'int', 'float', 'tuple', 'datetime', 'calculated'];

    /**
     * Adds a header field (a form-level input shown above the table, kept at the root of the
     * form's data), or changes the one at `$index` (its key stays).
     *
     * @param  array<string, mixed>  $input
     */
    public static function saveHeaderField(FormTemplate $template, array $input, ?int $index = null): void
    {
        $schema = $template->schema;
        $field = self::definition($input, topLevel: true);

        if (! in_array($field['data_type'], self::HEADER_TYPES, true)) {
            $field['data_type'] = 'text';
        }

        unset($field['cascadable'], $field['sub_fields']);
        $headers = $schema['header_fields'] ?? [];

        if ($index !== null) {
            $existing = $headers[$index] ?? throw new RuntimeException('That header field no longer exists.');
            $field['field_key'] = $existing['field_key'];
            $headers[$index] = $field;
        } else {
            if (collect($headers)->contains('field_key', $field['field_key'])) {
                throw new RuntimeException("There is already a header field with the key {$field['field_key']}.");
            }

            if ($field['field_key'] === 'comments' || in_array($field['field_key'], FormFunction::activeKeys(), true) || in_array($field['field_key'], ['approval', 'return', 'suggestions'], true)) {
                throw new RuntimeException("{$field['field_key']} is reserved. Choose another key.");
            }

            $headers[] = $field;
        }

        $schema['header_fields'] = array_values($headers);
        $template->schema = $schema;
        $template->save();
    }

    public static function deleteHeaderField(FormTemplate $template, string $key): void
    {
        $schema = $template->schema;
        $schema['header_fields'] = array_values(array_filter($schema['header_fields'] ?? [], fn ($f) => $f['field_key'] !== $key));
        $template->schema = $schema;
        $template->save();
    }

    /**
     * @param  list<string>  $order
     */
    public static function reorderHeaderFields(FormTemplate $template, array $order): void
    {
        $schema = $template->schema;
        $byKey = collect($schema['header_fields'] ?? [])->keyBy('field_key');

        $sorted = collect($order)->filter(fn ($key) => $byKey->has($key))->unique()->map(fn ($key) => $byKey[$key]);
        $rest = $byKey->reject(fn ($f, $key) => in_array($key, $order, true));

        $schema['header_fields'] = $sorted->concat($rest)->values()->all();
        $template->schema = $schema;
        $template->save();
    }

    public static function deleteField(FormTemplate $template, string $key): void
    {
        $schema = $template->schema;
        $schema['fields'] = array_values(array_filter($schema['fields'] ?? [], fn ($f) => $f['field_key'] !== $key));
        self::persist($template, $schema);
    }

    public static function deleteSubField(FormTemplate $template, string $parentKey, string $key): void
    {
        $schema = $template->schema;

        foreach ($schema['fields'] as &$field) {
            if ($field['field_key'] === $parentKey) {
                $field['sub_fields'] = array_values(array_filter($field['sub_fields'] ?? [], fn ($s) => $s['field_key'] !== $key));
            }
        }
        unset($field);

        self::persist($template, $schema);
    }

    /**
     * @param  list<string>  $order  Column keys, first to last; any left out keep their place at the end.
     */
    public static function reorder(FormTemplate $template, array $order): void
    {
        $schema = $template->schema;
        $byKey = collect($schema['fields'] ?? [])->keyBy('field_key');

        $sorted = collect($order)->filter(fn ($key) => $byKey->has($key))->unique()->map(fn ($key) => $byKey[$key]);
        $rest = $byKey->reject(fn ($f, $key) => in_array($key, $order, true));

        $schema['fields'] = $sorted->concat($rest)->values()->all();
        self::persist($template, $schema);
    }

    /** `true`, or what is wrong with the formula, checked against made-up values for the columns. */
    public static function checkFormula(FormTemplate $template, string $formula): true|string
    {
        $dummy = [];

        foreach ($template->schema['fields'] ?? [] as $field) {
            $dummy[$field['field_key']] = $field['data_type'] === 'field_group'
                ? collect($field['sub_fields'] ?? [])->mapWithKeys(fn ($s) => [$s['field_key'] => self::dummy($s['data_type'])])->all()
                : self::dummy($field['data_type']);
        }

        return FormulaEvaluator::validate($formula, $dummy);
    }

    private static function dummy(string $type): mixed
    {
        return match ($type) {
            'int', 'float', 'calculated' => 1,
            'datetime' => '2026-01-01',
            default => 'sample',
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function definition(array $input, bool $topLevel): array
    {
        $type = in_array($input['data_type'] ?? 'string', self::DATA_TYPES, true) ? $input['data_type'] : 'string';
        $key = strtolower(trim((string) ($input['field_key'] ?? '')));
        $key = $key === '' ? 'field_'.substr(md5(uniqid('', true)), 0, 8) : preg_replace('/[^a-z0-9_]/', '_', $key);

        $field = [
            'field_key' => $key,
            'label' => trim((string) ($input['label'] ?? '')),
            'data_type' => $type,
            'required' => ! empty($input['required']),
            'active' => $topLevel ? ! empty($input['active']) : true,
        ];

        $entry = trim((string) ($input['entry_type'] ?? ''));

        if ($entry !== '' && in_array($entry, self::ENTRY_TYPES, true)) {
            $field['entry_type'] = $entry;
        }

        if ($type === 'tuple') {
            $values = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($input['tuple_values'] ?? '')) ?: [])));

            if ($values !== []) {
                $field['tuple_values'] = $values;
            }
        }

        if ($type === 'calculated') {
            $field['formula'] = trim((string) ($input['formula'] ?? ''));
        }

        if ($topLevel) {
            $field['cascadable'] = ! empty($input['cascadable']);

            if ($type === 'field_group') {
                $field['sub_fields'] = [];
            }
        }

        return $field;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private static function persist(FormTemplate $template, array $schema): void
    {
        $schema['field_keys'] = array_values(array_map(fn ($f) => $f['field_key'], $schema['fields'] ?? []));
        $template->schema = $schema;
        $template->save();
    }
}
