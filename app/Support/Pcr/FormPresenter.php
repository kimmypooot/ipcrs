<?php

namespace App\Support\Pcr;

use App\Models\FormFunction;
use App\Models\PcrForm;
use App\Models\Signatory;
use App\Models\User;

/**
 * A form as the pages receive it: the layout, the content, who is named on it,
 * what the signed-in person may do, and its rating.
 */
class FormPresenter
{
    /**
     * The row shown in a list.
     *
     * @return array<string, mixed>
     */
    public static function summary(PcrForm $form): array
    {
        return [
            'id' => $form->id,
            'kind' => $form->kind()->value,
            'status' => $form->status->value,
            'status_label' => $form->status->label(),
            'period_name' => $form->period_name,
            'period_start' => $form->period_start?->toDateString(),
            'period_end' => $form->period_end?->toDateString(),
            'owner' => $form->owner->only('id', 'name', 'position', 'office', 'photo_url'),
            'submitted_at' => $form->submitted_at?->toIso8601String(),
            'updated_at' => $form->updated_at?->toIso8601String(),
            'archived' => $form->trashed(),
            'committed' => $form->signoff('commit') !== null,
            'discussed' => $form->signoff('discussed') !== null,
            'accomplishment_status' => $form->accomplishment_status->value,
            'accomplishment_label' => $form->accomplishment_status->label(),
            'rows' => self::rowCount($form->data ?? []),
            'cascaded_to' => $form->relationLoaded('children') ? $form->children->count() : null,        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(PcrForm $form, User $viewer): array
    {
        $form->loadMissing(['template.type', 'version', 'owner', 'supervisor', 'agencyHead', 'officeHead', 'parent.owner', 'children.owner', 'revisions.actor']);

        $schema = $form->schema();
        $functions = FormFunction::query()->active()->get(['key', 'name']);
        $weights = Weights::distribution(FormFunction::query()->active()->get());
        $data = $form->data ?? [];

        $final = Rating::finalAverage($data, $schema, $weights);

        return [
            ...self::summary($form),
            'kind_label' => $form->kind()->label(),
            'schema' => [
                'fields' => collect($schema['fields'] ?? [])->filter(fn ($f) => $f['active'] ?? false)->values()->all(),
                'header_fields' => collect($schema['header_fields'] ?? [])->filter(fn ($f) => $f['active'] ?? false)->values()->all(),
            ],
            'functions' => $functions->map(fn ($f) => ['key' => $f->key, 'name' => $f->name, 'weight' => $weights[$f->key] ?? null])->all(),
            'data' => $data,
            'people' => self::people($data),
            'supervisor_user_id' => $form->supervisor?->user_id,
            'agency_head_user_id' => $form->agencyHead?->user_id,
            'office_head_user_id' => $form->officeHead?->user_id,
            'supervisor' => self::signatory($form->supervisor),
            'agency_head' => self::signatory($form->agencyHead),
            'office_head' => self::signatory($form->officeHead),
            'parent' => $form->parent ? ['id' => $form->parent->id, 'kind' => $form->parent->kind()->value, 'owner' => $form->parent->owner->name] : null,
            'children' => $form->children->map(fn (PcrForm $c) => [
                'id' => $c->id,
                'kind' => $c->kind()->value,
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'owner' => $c->owner->name,
                'owner_photo_url' => $c->owner->photo_url,
            ])->all(),
            'rating' => [
                'average' => $final,
                'adjectival' => Rating::adjectival($final),
                'by_function' => $functions->map(function ($f) use ($data, $schema, $weights) {
                    $average = Rating::finalAverage([$f->key => $data[$f->key] ?? []], $schema, [$f->key => 1.0]);

                    return ['key' => $f->key, 'name' => $f->name, 'average' => $average, 'weight' => $weights[$f->key] ?? null, 'rows' => count($data[$f->key] ?? [])];
                })->all(),
            ],
            'approval' => $data['approval'] ?? null,
            'return' => $data['return'] ?? null,
            'revisions' => $form->revisions->sortByDesc('id')->take(20)->map(fn ($r) => [
                'event' => $r->event,
                'status' => $r->status,
                'actor' => $r->actor?->name,
                'at' => $r->created_at?->toIso8601String(),
            ])->values()->all(),
            'signoffs' => collect(['commit', 'discussed'])->mapWithKeys(fn (string $name) => [$name => self::signoff($form, $name)])->all(),
            'head_of_office' => $form->officeHead?->only('id', 'name', 'position'),
            'development_plan' => [
                'needed' => $form->needsDevelopmentPlan(),
                'due' => $form->needsDevelopmentPlan() ? $form->developmentPlanDueOn()?->toDateString() : null,
                'can_manage' => $viewer->can('manageDevelopmentPlan', $form),
                'plan' => $form->developmentPlan?->only('aim', 'objective', 'target_date', 'review_date', 'achieved_date', 'task', 'outcome', 'comments', 'next_step', 'notice_given_on'),
            ],
            'accomplishment' => [
                'status' => $form->accomplishment_status->value,
                'label' => $form->accomplishment_status->label(),
                'approval' => $data['accomplishment_review']['approval'] ?? null,
                'return' => $data['accomplishment_review']['return'] ?? null,
                'can' => collect(['editAccomplishment', 'submitAccomplishment', 'approveAccomplishment', 'returnAccomplishment'])
                    ->mapWithKeys(fn (string $ability) => [$ability => $viewer->can($ability, $form)])->all(),
            ],
            'can_copy' => $viewer->can('create', [PcrForm::class, $form->kind()]),
            'can' => collect(['update', 'submit', 'commit', 'acknowledge', 'approve', 'return', 'cascade', 'recascade', 'complete', 'archive', 'restore', 'delete'])
                ->mapWithKeys(fn (string $ability) => [$ability => $viewer->can($ability, $form)])
                ->all(),
        ];
    }

    /**
     * What the printed form needs, laid out as the legacy PDF was: only the functions with rows
     * are weighed (all of them when none has), and a "targets" print leaves the accomplishment
     * columns empty.
     *
     * @return array<string, mixed>
     */
    public static function forPrint(PcrForm $form, ?string $section): array
    {
        $form->loadMissing(['template.type', 'version', 'owner', 'supervisor', 'agencyHead', 'officeHead']);

        $schema = $form->schema();
        $fields = collect($schema['fields'] ?? [])->filter(fn ($f) => $f['active'] ?? true)->values()->all();
        $data = $form->data ?? [];
        $targetsOnly = $section === 'target';

        $functions = FormFunction::query()->active()->get();
        $used = $functions->filter(fn ($f) => ! empty($data[$f->key] ?? []));
        $weights = Weights::distribution($used->isEmpty() ? $functions : $used);
        $functions = $functions->filter(fn ($f) => ($weights[$f->key] ?? 0) > 0);

        if ($targetsOnly) {
            $blank = collect($fields)->filter(fn ($f) => isset($f['entry_type']) && ! in_array(strtolower($f['entry_type']), ['target', 'target & accomplishment'], true))->pluck('field_key')->all();

            foreach ($functions as $fn) {
                foreach ($data[$fn->key] ?? [] as $i => $row) {
                    foreach ($blank as $key) {
                        unset($data[$fn->key][$i][$key]);
                    }
                }
            }
        }

        $final = Rating::finalAverage($data, $schema, $weights);
        $start = $form->period_start;
        $end = $form->period_end;

        return [
            'kind' => $form->kind()->value,
            'title' => $form->template->type->name,
            'id' => $form->id,
            'owner' => $form->owner->only('name', 'position', 'office'),
            'supervisor' => self::signatory($form->supervisor),
            'office_head' => self::signatory($form->officeHead),
            'period' => $start && $end ? $start->format('F').' - '.$end->format('F, Y') : $form->period_name,
            'fields' => $fields,
            'functions' => $functions->map(fn ($f) => ['key' => $f->key, 'name' => $f->name, 'percent' => round($weights[$f->key] * 100)])->values()->all(),
            'data' => $data,
            'final' => $final,
        ];
    }

    /**
     * Who signed off, and when.
     *
     * @return array{by: ?string, at: string}|null
     */
    private static function signoff(PcrForm $form, string $name): ?array
    {
        $signoff = $form->signoff($name);

        return $signoff === null ? null : ['by' => User::query()->whereKey($signoff['by'])->value('name'), 'at' => $signoff['at']];
    }

    /**
     * How many rows a form has, across its functions.
     *
     * @param  array<string, mixed>  $data
     */
    private static function rowCount(array $data): int
    {
        // The same list for every form on a page: one query per request.
        $attributes = request()->attributes;
        $keys = $attributes->get('ipcrs.function_keys') ?? tap(FormFunction::activeKeys(), fn ($k) => $attributes->set('ipcrs.function_keys', $k));

        return (int) collect($keys)->sum(fn (string $key) => is_array($data[$key] ?? null) ? count($data[$key]) : 0);
    }

    /**
     * The names of the people a form's rows are cascaded to, by user id.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private static function people(array $data): array
    {
        $ids = collect(FormFunction::activeKeys())
            ->flatMap(fn (string $key) => collect($data[$key] ?? [])->flatMap(fn ($row) => is_array($row) ? ($row['cascade_users'] ?? []) : []))
            ->map(fn ($id) => (int) $id)->unique()->values();

        return User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function signatory(?Signatory $signatory): ?array
    {
        return $signatory?->only('id', 'name', 'position', 'office');
    }
}
