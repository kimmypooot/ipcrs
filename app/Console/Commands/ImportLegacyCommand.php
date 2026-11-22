<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\FormFunction;
use App\Models\FormRevision;
use App\Models\FormTemplate;
use App\Models\FormTemplateVersion;
use App\Models\FormType;
use App\Models\PcrForm;
use App\Models\PcrNotification;
use App\Models\Signatory;
use App\Models\Standard;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies the legacy IPCRS (`netu_*` tables) into this app. Reads the legacy
 * database (connection `legacy`, LEGACY_DB_*) and IMIS (connection `imis`,
 * IMIS_DB_*, read only) and can be run again: every row is matched on its
 * `legacy_id`.
 *
 * The legacy login table (`users_cscro8`, with its PMS access roles) is not
 * read: people and roles now come from IMIS. A legacy user id is resolved to the
 * IMIS account that carries it as `users.legacy_id`; that person gets a stub
 * linked by `imis_user_id`, which their first sign-in completes. A form whose
 * owner IMIS does not know is skipped and listed.
 *
 * The user ids inside a form (who each row is cascaded to) and the ids of the
 * forms a row was cascaded from are rewritten to this app's ids, and the
 * cascade markers of the OPCR and DPCR generations are unified
 * (`__locked_from_parent`, `__origin_form_id`).
 */
#[AsCommand(name: 'ipcrs:import-legacy', description: 'Copy templates, forms, notifications and standards from the legacy IPCRS tables')]
class ImportLegacyCommand extends Command
{
    protected $signature = 'ipcrs:import-legacy {--dry-run : Count what would be copied and write nothing}';

    /** @var array<int, int> legacy user id => users.id */
    private array $people = [];

    /** @var array<int, int> legacy form id => pcr_forms.id */
    private array $forms = [];

    /** @var array<int, int> legacy template id => form_templates.id */
    private array $templates = [];

    /** @var array<int, int> legacy template history id => form_template_versions.id */
    private array $versions = [];

    /** @var array<string, int> */
    private array $counts = ['people' => 0, 'templates' => 0, 'versions' => 0, 'signatories' => 0, 'forms' => 0, 'revisions' => 0, 'notifications' => 0, 'standards' => 0];

    /** @var list<string> */
    private array $skipped = [];

    private int $unresolvedCascadeUsers = 0;

    public function handle(): int
    {
        $legacy = DB::connection('legacy');
        $imis = DB::connection('imis');

        try {
            $legacy->getPdo();
            $imis->getPdo();
        } catch (Throwable $e) {
            $this->error('Could not connect: '.$e->getMessage());
            $this->line('Set LEGACY_DB_* to the database holding the legacy netu_* tables and IMIS_DB_* to IMIS.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        DB::beginTransaction();

        try {
            $this->base();
            $this->people($legacy, $imis);
            $this->templates($legacy);
            $this->signatories($legacy);
            $this->standards($legacy);
            $this->forms($legacy);
            $this->revisions($legacy);
            $this->notifications($legacy);
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Import stopped, nothing was saved: '.$e->getMessage());

            return self::FAILURE;
        }

        $dry ? DB::rollBack() : DB::commit();

        $this->table(['Copied', 'Rows'], collect($this->counts)->map(fn ($n, $what) => [$what, $n])->values()->all());
        $this->line($dry ? 'Dry run: nothing was written.' : 'Done.');

        if ($this->unresolvedCascadeUsers > 0) {
            $this->warn("{$this->unresolvedCascadeUsers} cascade assignments named people IMIS does not know (legacy_id); they were dropped.");
        }

        foreach ($this->skipped as $line) {
            $this->warn($line);
        }

        return self::SUCCESS;
    }

    /** The form kinds and functions, as the seeder makes them. */
    private function base(): void
    {
        (new DatabaseSeeder)->run();
    }

    /**
     * Stubs for every IMIS account behind a legacy user a form mentions.
     */
    private function people(Connection $legacy, Connection $imis): void
    {
        $ids = collect([
            $legacy->table('netu_pcr_forms')->pluck('user_id'),
            $legacy->table('netu_user_record')->pluck('user_id'),
            $legacy->table('netu_pcr_notifications')->pluck('user_id'),
            $legacy->table('netu_form_templates')->pluck('created_by'),
        ]);

        foreach ($legacy->table('netu_pcr_forms')->pluck('form_data_json') as $json) {
            foreach ($this->decode($json) as $rows) {
                foreach (is_array($rows) ? $rows : [] as $row) {
                    $ids->push(is_array($row) ? ($row['cascade_users'] ?? []) : []);
                }
            }
        }

        $ids = $ids->flatten()->filter(fn ($id) => (int) $id > 0)->map(fn ($id) => (int) $id)->unique()->values();

        $units = $imis->table('organizational_units')->pluck('name', 'id');

        foreach ($imis->table('users')->whereIn('legacy_id', $ids)->get(['id', 'legacy_id', 'name', 'username', 'email', 'position', 'organizational_unit_id']) as $row) {
            $user = User::query()->where('imis_user_id', $row->id)->first() ?? new User;

            if (! $user->exists) {
                $user->fill([
                    'imis_user_id' => $row->id,
                    'username' => $row->username,
                    'name' => $row->name,
                    'email' => $row->email ?: null,
                    'role' => UserRole::Staff,
                    'position' => $row->position ?: null,
                    'office' => $units[$row->organizational_unit_id] ?? null,
                ])->save();
                $this->counts['people']++;
            }

            $this->people[(int) $row->legacy_id] = $user->id;
        }
    }

    private function templates(Connection $legacy): void
    {
        $types = FormType::query()->pluck('id', 'code');
        $legacyTypes = $legacy->table('netu_pcr_form_types')->pluck('acronym', 'id');

        foreach ($legacy->table('netu_form_templates')->orderBy('id')->get() as $row) {
            $template = FormTemplate::query()->where('legacy_id', $row->id)->first() ?? new FormTemplate;
            $isNew = ! $template->exists;
            $template->fill([
                'form_type_id' => $types[$legacyTypes[$row->form_type_id]],
                'name' => $row->template_name,
                'schema' => $this->decode($row->schema_json),
                'is_active' => (bool) $row->is_active,
                'created_by' => $this->people[(int) $row->created_by] ?? null,
                'legacy_id' => $row->id,
            ])->save();
            $this->templates[(int) $row->id] = $template->id;
            $this->counts['templates'] += $isNew ? 1 : 0;
        }

        foreach ($legacy->table('netu_form_templates_history')->orderBy('id')->get() as $row) {
            if (! isset($this->templates[(int) $row->form_template_id])) {
                continue;
            }

            $version = FormTemplateVersion::query()->where('legacy_id', $row->id)->first() ?? new FormTemplateVersion;
            $isNew = ! $version->exists;
            $version->fill([
                'form_template_id' => $this->templates[(int) $row->form_template_id],
                'form_type_id' => $types[$legacyTypes[$row->form_type_id]],
                'name' => $row->template_name,
                'schema' => $this->decode($row->schema_json),
                'snapshot_at' => $row->snapshot_at,
                'legacy_id' => $row->id,
            ])->save();
            $this->versions[(int) $row->id] = $version->id;
            $this->counts['versions'] += $isNew ? 1 : 0;
        }
    }

    private function signatories(Connection $legacy): void
    {
        foreach ($legacy->table('netu_user_record')->orderBy('id')->get() as $row) {
            $signatory = Signatory::query()->where('legacy_user_record_id', $row->id)->first() ?? new Signatory;
            $isNew = ! $signatory->exists;
            $signatory->fill([
                'user_id' => $this->people[(int) $row->user_id] ?? null,
                'name' => trim($row->fname.' '.($row->minitial ? $row->minitial.' ' : '').$row->lname),
                'position' => $row->position ?: null,
                'office' => $row->fo_rsu ?: null,
                'snapshot_at' => $row->snapshot_at,
                'legacy_user_record_id' => $row->id,
            ])->save();
            $this->counts['signatories'] += $isNew ? 1 : 0;
        }

        foreach ($legacy->table('netu_guest_record')->orderBy('id')->get() as $row) {
            $signatory = Signatory::query()->where('legacy_guest_id', $row->id)->first() ?? new Signatory;
            $isNew = ! $signatory->exists;
            $signatory->fill([
                'name' => $row->display_name,
                'position' => $row->position ?: null,
                'office' => $row->fo_rsu ?: null,
                'snapshot_at' => $row->created_at,
                'legacy_guest_id' => $row->id,
            ])->save();
            $this->counts['signatories'] += $isNew ? 1 : 0;
        }
    }

    private function standards(Connection $legacy): void
    {
        foreach ($legacy->table('netu_summary_of_standard')->orderBy('id')->get() as $row) {
            $standard = Standard::query()->where('legacy_id', $row->id)->first() ?? new Standard;
            $isNew = ! $standard->exists;
            $standard->fill([
                'strategic_objective' => $row->strategic_objective,
                'indicator' => $row->cpi,
                'target' => $row->target_value,
                'is_active' => (bool) $row->active,
                'legacy_id' => $row->id,
            ])->save();
            $this->counts['standards'] += $isNew ? 1 : 0;
        }
    }

    private function forms(Connection $legacy): void
    {
        $record = fn (?int $id, string $column) => $id ? Signatory::query()->where($column, $id)->value('id') : null;
        $signatory = fn (?int $recordId, ?int $guestId) => $record($recordId, 'legacy_user_record_id') ?? $record($guestId, 'legacy_guest_id');

        $rows = $legacy->table('netu_pcr_forms')->orderBy('id')->get();

        foreach ($rows as $row) {
            $owner = $this->people[(int) $row->user_id] ?? null;

            if ($owner === null) {
                $this->skipped[] = "Form #{$row->id} skipped: its owner (legacy user {$row->user_id}) has no IMIS account carrying that legacy_id.";

                continue;
            }

            $form = PcrForm::withTrashed()->where('legacy_id', $row->id)->first() ?? new PcrForm;
            $isNew = ! $form->exists;

            $form->forceFill([
                'form_template_id' => $this->templates[(int) $row->form_template_id],
                'form_template_version_id' => $this->versions[(int) $row->form_template_history_id] ?? null,
                'user_id' => $owner,
                'supervisor_id' => $signatory($row->supervisor_id, $row->supervisor_guest_id),
                'agency_head_id' => $signatory($row->agency_head_id, $row->agency_head_guest_id),
                'office_head_id' => $signatory($row->office_head_id, $row->office_head_guest_id),
                'period_name' => $row->period_name,
                'period_start' => $row->period_start,
                'period_end' => $row->period_end,
                'status' => $row->status,
                'submitted_at' => $row->submitted_at,
                'legacy_id' => $row->id,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
                'deleted_at' => $row->deleted_at,
                'data' => [],
            ])->save();

            $this->forms[(int) $row->id] = $form->id;
            $this->counts['forms'] += $isNew ? 1 : 0;
        }

        // The ids of the forms rows came from are known only now.
        foreach ($rows as $row) {
            if (! isset($this->forms[(int) $row->id])) {
                continue;
            }

            PcrForm::withTrashed()->whereKey($this->forms[(int) $row->id])->update([
                'cascaded_from' => $row->cascaded_from ? ($this->forms[(int) $row->cascaded_from] ?? null) : null,
                'data' => json_encode($this->content($this->decode($row->form_data_json))),
            ]);
        }
    }

    /**
     * A form's content with its ids rewritten and its review trail in the shape this app keeps it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function content(array $data): array
    {
        foreach (FormFunction::activeKeys() as $section) {
            foreach ($data[$section] ?? [] as $i => $row) {
                if (! is_array($row)) {
                    continue;
                }

                if (isset($row['cascade_users'])) {
                    $users = collect($row['cascade_users'])->map(fn ($id) => $this->people[(int) $id] ?? null);
                    $this->unresolvedCascadeUsers += $users->filter(fn ($id) => $id === null)->count();
                    $row['cascade_users'] = $users->filter()->values()->all();
                }

                foreach (['__assigned_after_cascade'] as $listKey) {
                    if (isset($row[$listKey]) && is_array($row[$listKey])) {
                        $row[$listKey] = collect($row[$listKey])->map(fn ($id) => $this->people[(int) $id] ?? null)->filter()->values()->all();
                    }
                }

                $data[$section][$i] = $this->cascadeMarkers($row);
            }
        }

        if (isset($data['return_reason'])) {
            $data['return'] = ['reason' => $data['return_reason'], 'by' => $this->people[(int) ($data['returned_by'] ?? 0)] ?? null, 'at' => $data['returned_at'] ?? null];
        }

        if (isset($data['approval_comments']) || isset($data['approved_at'])) {
            $data['approval'] = ['comments' => $data['approval_comments'] ?? null, 'by' => $this->people[(int) ($data['approved_by'] ?? 0)] ?? null, 'at' => $data['approved_at'] ?? null];
        }

        if (isset($data['review_suggestions'])) {
            $data['suggestions'] = $data['review_suggestions'];
        }

        unset($data['return_reason'], $data['returned_by'], $data['returned_at'], $data['approval_comments'], $data['approved_by'], $data['approved_at'], $data['review_suggestions']);

        return $data;
    }

    /**
     * The OPCR-generation and DPCR-generation markers become one set pointing at this app's form ids.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function cascadeMarkers(array $row): array
    {
        $originId = $row['__origin_dpcr_form_id'] ?? $row['__origin_opcr_form_id'] ?? null;

        if ($originId !== null) {
            $row['__origin_form_id'] = $this->forms[(int) $originId] ?? null;
            $row['__locked_from_parent'] = true;
        }

        if (isset($row['__origin_row_ref']) && is_string($row['__origin_row_ref'])) {
            [$legacyForm, $rest] = array_pad(explode(':', $row['__origin_row_ref'], 2), 2, '');
            $row['__origin_row_ref'] = ($this->forms[(int) $legacyForm] ?? $legacyForm).':'.$rest;
        }

        unset($row['__locked_from_dpcr'], $row['__locked_from_opcr'], $row['__origin_dpcr_form_id'], $row['__origin_opcr_form_id']);

        return $row;
    }

    private function revisions(Connection $legacy): void
    {
        foreach ($legacy->table('netu_pcr_form_history')->orderBy('id')->get() as $row) {
            if (! isset($this->forms[(int) $row->form_id])) {
                continue;
            }

            $revision = FormRevision::query()->where('legacy_id', $row->id)->first() ?? new FormRevision;
            $isNew = ! $revision->exists;
            $revision->fill([
                'pcr_form_id' => $this->forms[(int) $row->form_id],
                'actor_id' => null,
                'event' => $row->status,
                'status' => $row->status,
                'data' => $this->content($this->decode($row->form_data_json)),
                'created_at' => $row->snapshot_at,
                'legacy_id' => $row->id,
            ])->save();
            $this->counts['revisions'] += $isNew ? 1 : 0;
        }
    }

    private function notifications(Connection $legacy): void
    {
        foreach ($legacy->table('netu_pcr_notifications')->orderBy('id')->get() as $row) {
            $form = $this->forms[(int) $row->form_id] ?? null;
            $user = $this->people[(int) $row->user_id] ?? null;

            if ($form === null || $user === null) {
                continue;
            }

            $notification = PcrNotification::query()->where('legacy_id', $row->id)->first() ?? new PcrNotification;
            $isNew = ! $notification->exists;
            $notification->fill([
                'pcr_form_id' => $form,
                'user_id' => $user,
                'type' => $row->type,
                'message' => $row->message,
                'read_at' => $row->is_read ? $row->created_at : null,
                'created_at' => $row->created_at,
                'legacy_id' => $row->id,
            ])->save();
            $this->counts['notifications'] += $isNew ? 1 : 0;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(?string $json): array
    {
        $value = $json === null ? [] : json_decode($json, true);

        return is_array($value) ? $value : [];
    }
}
