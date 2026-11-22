<?php

namespace App\Support\Pcr;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\FormFunction;
use App\Models\FormTemplate;
use App\Models\FormType;
use App\Models\PcrForm;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hands a form down a level. Each row of the parent names the people it is
 * cascaded to (`cascade_users`, a list of user ids); every person named gets a
 * draft of the next form kind with just their rows. A cascaded row carries
 * markers back to the parent row it came from and its cascadable columns are
 * locked (see Workflow::save). Recascading pushes later changes down to
 * forms already created.
 */
class Cascade
{
    /** The markers a cascaded row carries; none of them is ever passed on again. */
    public const MARKERS = ['__origin_row_ref', '__locked_from_parent', '__origin_form_id', '__origin_section', '__origin_index', '__created_after_cascade', '__cascaded_original_values'];

    public function __construct(private Workflow $workflow) {}

    /**
     * Creates a child form for everyone the parent's rows name.
     *
     * @return list<PcrForm>
     */
    public function cascade(PcrForm $parent, User $actor): array
    {
        $kind = $parent->kind();

        if (! $kind->cascades()) {
            throw new RuntimeException('An IPCR is not cascaded.');
        }

        $allowed = $kind === FormKind::Opcr ? [FormStatus::Draft] : [FormStatus::Draft, FormStatus::Cascaded];

        if (! in_array($parent->status, $allowed, true)) {
            throw new RuntimeException("A {$kind->value} that is {$parent->status->label()} cannot be cascaded.");
        }

        if ($parent->children()->exists()) {
            throw new RuntimeException("This {$kind->value} has already been cascaded. Use recascade to push changes.");
        }

        $userIds = $this->cascadeUserIds($parent);

        if ($userIds === []) {
            throw new RuntimeException('Pick who each row is cascaded to before cascading.');
        }

        $users = User::query()->whereIn('id', $userIds)->get()->keyBy('id');

        return DB::transaction(function () use ($parent, $actor, $kind, $userIds, $users) {
            $created = [];
            $parent->form_template_version_id = $parent->template->freeze()->id;

            foreach ($userIds as $userId) {
                $user = $users->get($userId) ?? throw new RuntimeException("Someone named for cascading (#{$userId}) has no account here yet.");
                $childKind = $this->childKindFor($kind, $user);
                $rows = $this->rowsFor($parent, $userId, $childKind);

                if ($rows === []) {
                    continue;
                }

                $child = PcrForm::create([
                    'form_template_id' => $this->activeTemplate($childKind)->id,
                    'user_id' => $userId,
                    // The child's supervisor is the parent's owner; unit heads are reviewed by them.
                    'supervisor_id' => $this->workflow->signatoryFor($parent->owner)->id,
                    'agency_head_id' => $parent->agency_head_id,
                    'office_head_id' => $parent->office_head_id,
                    'cascaded_from' => $parent->id,
                    'period_name' => $parent->period_name,
                    'period_start' => $parent->period_start,
                    'period_end' => $parent->period_end,
                    'status' => FormStatus::Draft,
                    'data' => $rows,
                ]);

                $this->workflow->notify($child, $userId, 'cascaded', "An {$kind->value} has been cascaded to you. Please review your {$childKind->value} targets.");
                $created[] = $child;
            }

            if ($created === []) {
                throw new RuntimeException('No rows were assigned to anyone.');
            }

            $this->workflow->move($parent, FormStatus::Cascaded, $actor, 'cascaded');

            return $created;
        });
    }

    /**
     * Pushes the parent's later changes into the forms already cascaded: a parent row's
     * columns that the child still holds at the value first cascaded are updated, and rows
     * added or newly assigned since are appended. Returns the children that changed.
     *
     * @return list<PcrForm>
     */
    public function recascade(PcrForm $parent, User $actor): array
    {
        if ($parent->status !== FormStatus::Cascaded) {
            throw new RuntimeException('Only a cascaded form can be recascaded.');
        }

        $children = $parent->children()->with('template.type')->get();

        if ($children->isEmpty()) {
            throw new RuntimeException('There are no cascaded forms to update.');
        }

        $parentData = $parent->data ?? [];

        // Anyone named since the first cascade gets a form of their own.
        $existing = $children->pluck('user_id')->all();
        $newcomers = array_values(array_diff($this->cascadeUserIds($parent), $existing));

        return DB::transaction(function () use ($parent, $children, $parentData, $newcomers) {
            $changed = [];

            foreach ($children as $child) {
                $data = $child->data ?? [];
                $new = $this->mergeIntoChild($parent, $parentData, $data, $child->user_id, $this->cascadableKeys($child->template->schema));

                if ($new !== $data) {
                    $child->data = $new;
                    $child->save();
                    $changed[] = $child;
                }
            }

            foreach ($newcomers as $userId) {
                $user = User::query()->find($userId);
                $childKind = $user ? $this->childKindFor($parent->kind(), $user) : null;
                $rows = $childKind ? $this->rowsFor($parent, $userId, $childKind) : [];

                if ($rows === []) {
                    continue;
                }

                $changed[] = $child = PcrForm::create([
                    'form_template_id' => $this->activeTemplate($childKind)->id,
                    'user_id' => $userId,
                    'supervisor_id' => $this->workflow->signatoryFor($parent->owner)->id,
                    'agency_head_id' => $parent->agency_head_id,
                    'office_head_id' => $parent->office_head_id,
                    'cascaded_from' => $parent->id,
                    'period_name' => $parent->period_name,
                    'period_start' => $parent->period_start,
                    'period_end' => $parent->period_end,
                    'status' => FormStatus::Draft,
                    'data' => $rows,
                ]);
                $this->workflow->notify($child, $userId, 'cascaded', "An {$parent->kind()->value} has been cascaded to you. Please review your {$childKind->value} targets.");
            }

            return $changed;
        });
    }

    /**
     * @return list<int> The distinct users named in the parent's rows.
     */
    public function cascadeUserIds(PcrForm $parent): array
    {
        $ids = [];

        foreach (FormFunction::activeKeys() as $key) {
            foreach ($parent->data[$key] ?? [] as $row) {
                foreach ($row['cascade_users'] ?? [] as $id) {
                    if ((int) $id > 0) {
                        $ids[(int) $id] = true;
                    }
                }
            }
        }

        return array_keys($ids);
    }

    /** A field office (or satellite) head receives an FOPCR; everyone else under an OPCR a DPCR. */
    private function childKindFor(FormKind $parentKind, User $user): FormKind
    {
        if ($parentKind !== FormKind::Opcr) {
            return FormKind::Ipcr;
        }

        $office = mb_strtolower((string) $user->office);

        return str_contains($office, 'field') || str_contains($office, 'satellite') ? FormKind::Fopcr : FormKind::Dpcr;
    }

    private function activeTemplate(FormKind $kind): FormTemplate
    {
        return FormTemplate::query()->where('form_type_id', FormType::forKind($kind)->id)->where('is_active', true)->latest('id')->first()
            ?? throw new RuntimeException("There is no active {$kind->value} template. Ask an administrator to set one.");
    }

    /**
     * The rows of the parent that name `$userId`, cut down to the child kind's cascadable columns.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function rowsFor(PcrForm $parent, int $userId, FormKind $childKind): array
    {
        $cascadable = $this->cascadableKeys($this->activeTemplate($childKind)->schema);
        $data = [];

        foreach (FormFunction::activeKeys() as $section) {
            $data[$section] = [];

            foreach ($parent->data[$section] ?? [] as $index => $row) {
                if (! is_array($row) || ! in_array($userId, array_map('intval', $row['cascade_users'] ?? []), true)) {
                    continue;
                }

                $data[$section][] = $this->childRow($parent, $section, $index, $row, $cascadable);
            }
        }

        return array_filter($data) === [] ? [] : $data;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, true>  $cascadable
     * @return array<string, mixed>
     */
    private function childRow(PcrForm $parent, string $section, int|string $index, array $row, array $cascadable): array
    {
        $out = [];

        foreach ($row as $key => $value) {
            if ($key === 'cascade_users' || in_array($key, self::MARKERS, true)) {
                continue;
            }

            if (isset($cascadable[$key])) {
                $out[$key] = $value;
            }
        }

        // Whoever is accountable on a division's row is named again by the unit head, per person.
        if (array_key_exists('accountable', $out) && $parent->kind() === FormKind::Opcr) {
            $out['accountable'] = [];
        }

        $ref = $row['__origin_row_ref'] ?? "{$parent->id}:{$section}:{$index}";

        return [...$out,
            '__locked_from_parent' => true,
            '__origin_form_id' => $parent->id,
            '__origin_section' => $section,
            '__origin_index' => $index,
            '__origin_row_ref' => $ref,
        ];
    }

    /**
     * @param  array<string, mixed>  $parentData
     * @param  array<string, mixed>  $childData
     * @return array<string, mixed>
     */
    private function mergeIntoChild(PcrForm $parent, array $parentData, array $childData, int $childUserId, array $cascadable): array
    {
        foreach (FormFunction::activeKeys() as $section) {
            $byRef = [];

            foreach ($childData[$section] ?? [] as $i => $row) {
                if (! empty($row['__origin_row_ref'])) {
                    $byRef[$row['__origin_row_ref']] = $i;
                }
            }

            foreach ($parentData[$section] ?? [] as $index => $parentRow) {
                if (! is_array($parentRow)) {
                    continue;
                }

                $ref = "{$parent->id}:{$section}:{$index}";
                $named = in_array($childUserId, array_map('intval', $parentRow['cascade_users'] ?? []), true);

                if (isset($byRef[$ref])) {
                    $childData[$section][$byRef[$ref]] = $this->refresh($childData[$section][$byRef[$ref]], $parentRow, $cascadable);
                } elseif ($named) {
                    $childData[$section][] = $this->childRow($parent, $section, $index, $parentRow, $cascadable);
                }
            }
        }

        return $childData;
    }

    /**
     * Updates a child row's cascadable columns to the parent's current values.
     *
     * @param  array<string, mixed>  $childRow
     * @param  array<string, mixed>  $parentRow
     * @param  array<string, true>  $cascadable
     * @return array<string, mixed>
     */
    private function refresh(array $childRow, array $parentRow, array $cascadable): array
    {
        foreach ($cascadable as $key => $_) {
            if (array_key_exists($key, $parentRow)) {
                $childRow[$key] = $parentRow[$key];
            }
        }

        return $childRow;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, true>
     */
    private function cascadableKeys(array $schema): array
    {
        $keys = [];

        foreach ($schema['fields'] ?? [] as $field) {
            if (! empty($field['cascadable'])) {
                $keys[$field['field_key']] = true;

                foreach ($field['sub_fields'] ?? [] as $sub) {
                    $keys[$sub['field_key']] = true;
                }
            }
        }

        return $keys;
    }
}
