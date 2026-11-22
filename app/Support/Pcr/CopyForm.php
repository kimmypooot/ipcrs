<?php

namespace App\Support\Pcr;

use App\Enums\FormStatus;
use App\Models\FormFunction;
use App\Models\FormTemplate;
use App\Models\FormType;
use App\Models\PcrForm;
use App\Models\User;
use RuntimeException;

/**
 * Starts a new draft from an existing form, for the next period or from a
 * colleague's as a model. Mode `target` keeps the targets and empties what
 * is filled in at the end of the period (accomplishments, ratings, remarks);
 * `accomplishment` keeps every column's content. Either way the copy is its own
 * form: nothing about the cascade, the review trail or who it was assigned to comes along.
 */
class CopyForm
{
    public function __construct(private Workflow $workflow) {}

    /**
     * @param  array{mode: string, period_name: string, period_start?: ?string, period_end?: ?string}  $options
     */
    public function copy(PcrForm $source, User $actor, array $options): PcrForm
    {
        $kind = $source->kind();
        $template = FormTemplate::query()->where('form_type_id', FormType::forKind($kind)->id)->where('is_active', true)->latest('id')->first()
            ?? throw new RuntimeException("There is no active {$kind->value} template. Ask an administrator to set one.");

        [$start, $end] = $this->period($options);

        return PcrForm::create([
            'form_template_id' => $template->id,
            'user_id' => $actor->id,
            'supervisor_id' => $source->supervisor_id,
            'agency_head_id' => $source->agency_head_id,
            'office_head_id' => $source->office_head_id,
            'period_name' => $options['period_name'],
            'period_start' => $start,
            'period_end' => $end,
            'status' => FormStatus::Draft,
            'data' => $this->content($source, $options['mode']),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function content(PcrForm $source, string $mode): array
    {
        $accomplishmentOnly = $mode === 'target' ? $this->accomplishmentColumns($source->schema()) : [];
        $data = $source->data ?? [];
        $out = [];

        foreach (FormFunction::activeKeys() as $section) {
            $out[$section] = [];

            foreach ($data[$section] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $row = array_filter($row, fn ($value, $key) => ! str_starts_with((string) $key, '__') && $key !== 'cascade_users', ARRAY_FILTER_USE_BOTH);

                foreach ($accomplishmentOnly as $key => $group) {
                    $row[$key] = $group ? array_fill_keys($group, null) : '';
                }

                if ($row !== []) {
                    $out[$section][] = $row;
                }
            }
        }

        $out['comments'] = $mode === 'target' ? '' : ($data['comments'] ?? '');

        return $out;
    }

    /**
     * The columns filled in at the end of the period, with the sub-field keys of a group
     * (an empty list for a plain column).
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, list<string>>
     */
    private function accomplishmentColumns(array $schema): array
    {
        $columns = [];

        foreach ($schema['fields'] ?? [] as $field) {
            $entry = strtolower((string) ($field['entry_type'] ?? ''));

            if ($entry === 'accomplishment' || str_starts_with($field['field_key'], 'rating') || $field['field_key'] === 'remarks') {
                $columns[$field['field_key']] = ($field['data_type'] ?? '') === 'field_group' ? array_column($field['sub_fields'] ?? [], 'field_key') : [];
            }
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{0: ?string, 1: ?string}
     */
    private function period(array $options): array
    {
        $year = now()->year;

        return match ($options['period_name']) {
            '1st Semester' => ["{$year}-01-01", "{$year}-06-30"],
            '2nd Semester' => ["{$year}-07-01", "{$year}-12-31"],
            'Annual' => ["{$year}-01-01", "{$year}-12-31"],
            default => [$options['period_start'] ?? null, $options['period_end'] ?? null],
        };
    }
}
