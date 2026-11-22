<?php

namespace App\Support\Pcr;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\AuditLog;
use App\Models\FormFunction;
use App\Models\FormRevision;
use App\Models\PcrForm;
use App\Models\PcrNotification;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Every change to a form's status, in one place: who may do it is the
 * FormPolicy's business, whether the form can do it now is this class's.
 * A move that is not allowed from the form's current status throws a
 * RuntimeException whose message is fit to show the person.
 */
class Workflow
{
    /**
     * Saves the form's content and, while the form is editable, the signatories and period.
     * Rows that came down a cascade keep their locked columns however the request was built.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $meta  supervisor_id, agency_head_id, office_head_id, period_name, period_start, period_end
     */
    public function save(PcrForm $form, array $data, array $meta = []): PcrForm
    {
        $this->assertEditable($form);

        $data = $this->keepLockedColumns($form, $data);

        $form->fill(array_intersect_key($meta, array_flip([
            'supervisor_id', 'agency_head_id', 'office_head_id', 'period_name', 'period_start', 'period_end',
        ])));
        // The ratee committed to the targets as they were: change them and the commitment is void.
        if ($form->kind() === FormKind::Ipcr && isset($data['signoffs']['commit'])
            && $this->targets($form->data ?? []) != $this->targets($data)) {
            unset($data['signoffs']['commit']);
        }

        $form->data = $data;
        $form->save();

        return $form;
    }

    public function submit(PcrForm $form, User $actor): PcrForm
    {
        $kind = $form->kind();

        if (! $kind->needsApproval()) {
            throw new RuntimeException("An {$kind->value} is cascaded, not submitted for approval.");
        }

        $this->assertCan($form, FormStatus::ForApproval);

        if ($kind === FormKind::Ipcr && $form->signoff('commit') === null) {
            throw new RuntimeException('The employee must commit to the targets before the plan is submitted for approval.');
        }

        if ($this->rowCount($form) === 0) {
            throw new RuntimeException('Add at least one row before submitting.');
        }

        return DB::transaction(function () use ($form, $actor, $kind) {
            $form->form_template_version_id = $form->template->freeze()->id;
            $form->submitted_at = now();
            $form->data = collect($form->data ?? [])->except('suggestions')->all();
            $this->move($form, FormStatus::ForApproval, $actor, 'submitted');

            if ($approver = $kind === FormKind::Ipcr ? $form->headOfOfficeId() : $form->approverId()) {
                $this->notify($form, $approver, 'submitted', "{$kind->value} of {$form->owner->name} is ready for your ".($kind === FormKind::Ipcr ? 'approval.' : 'review.'));
            }

            return $form;
        });
    }

    /**
     * The reviewer's note on one row, shown to the owner while they revise. An empty note removes it.
     * Notes only exist while the form waits on the reviewer; resubmitting clears them.
     */
    public function suggest(PcrForm $form, User $actor, string $section, int $index, ?string $text): PcrForm
    {
        if ($form->status !== FormStatus::ForApproval) {
            throw new RuntimeException('Suggestions can only be added while the form is waiting for review.');
        }

        if (! in_array($section, FormFunction::activeKeys(), true) || ! isset($form->data[$section][$index])) {
            throw new RuntimeException('That row no longer exists.');
        }

        $data = $form->data ?? [];
        $text = trim((string) $text);

        if ($text === '') {
            unset($data['suggestions'][$section][$index]);
        } else {
            $data['suggestions'][$section][$index] = ['text' => $text, 'by' => $actor->id, 'at' => now()->toDateTimeString()];
        }

        $form->data = $data;
        $form->save();

        return $form;
    }

    // ---- Accomplishments: a second review of an IPCR whose plan is already approved ----------

    /** Whether the owner may now enter (or revise) accomplishments. */
    public function canEditAccomplishment(PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            && $form->status === FormStatus::Approved
            && $form->accomplishment_status->isEditable();
    }

    /**
     * Saves accomplishments without being able to touch the approved plan: only the
     * columns that are not target columns take the new values, on the rows that already
     * exist, so what the reviewer approved cannot change however the request was built.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveAccomplishment(PcrForm $form, array $data): PcrForm
    {
        if (! $this->canEditAccomplishment($form)) {
            throw new RuntimeException('Accomplishments cannot be edited on this form now.');
        }

        $schema = $form->schema();
        $locked = self::targetKeys($schema['fields'] ?? []);
        $known = collect($schema['fields'] ?? [])->pluck('field_key')->all();
        $out = $form->data ?? [];

        foreach (FormFunction::activeKeys() as $section) {
            foreach ($out[$section] ?? [] as $i => $row) {
                $incoming = $data[$section][$i] ?? null;

                if (! is_array($incoming) || ! is_array($row)) {
                    continue;
                }

                foreach ($incoming as $key => $value) {
                    if (in_array($key, $known, true) && ! in_array($key, $locked, true)) {
                        $row[$key] = $value;
                    }
                }

                $out[$section][$i] = $row;
            }
        }

        foreach ($schema['header_fields'] ?? [] as $header) {
            $key = $header['field_key'];

            if (array_key_exists($key, $data) && ! in_array($key, self::targetKeys([$header]), true)) {
                $out[$key] = $data[$key];
            }
        }

        if (array_key_exists('comments', $data)) {
            $out['comments'] = (string) $data['comments'];
        }

        // What was discussed with the ratee was the assessment as it stood: change it and it must be discussed again.
        if (($form->data ?? []) != $out) {
            unset($out['signoffs']['discussed']);
        }

        $form->data = $out;
        $form->save();

        return $form;
    }

    public function submitAccomplishment(PcrForm $form, User $actor): PcrForm
    {
        if (! $this->canEditAccomplishment($form)) {
            throw new RuntimeException('Accomplishments can only be submitted once the plan is approved, and not while they wait for review.');
        }

        if ($form->signoff('discussed') === null) {
            throw new RuntimeException('Discuss the assessment with the employee first: they confirm it was discussed before it is submitted.');
        }

        return DB::transaction(function () use ($form, $actor) {
            $form->accomplishment_status = AccomplishmentStatus::ForApproval;
            $form->accomplishment_submitted_at = now();
            $form->save();
            $this->revise($form, $actor, 'accomplishment submitted');

            if ($approver = $form->headOfOfficeId()) {
                $this->notify($form, $approver, 'accomplishment_submitted', "The rated accomplishments of {$form->owner->name} are ready for your final rating.");
            }

            return $form;
        });
    }

    public function approveAccomplishment(PcrForm $form, User $actor, ?string $comments = null): PcrForm
    {
        $this->assertAccomplishmentsForReview($form);

        return DB::transaction(function () use ($form, $actor, $comments) {
            $form->data = $this->withReview($form, 'approval', ['comments' => $comments, 'by' => $actor->id, 'at' => now()->toDateTimeString()]);
            $form->accomplishment_status = AccomplishmentStatus::Approved;
            $form->save();
            $this->revise($form, $actor, 'accomplishment approved');
            $this->notifyOwnerAndSupervisor($form, $actor, 'accomplishment_approved', "The final rating of {$form->owner->name} has been approved.", 'Your final rating has been approved.');

            return $form;
        });
    }

    public function returnAccomplishment(PcrForm $form, User $actor, string $reason): PcrForm
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Say what needs to change before returning the accomplishments.');
        }

        $this->assertAccomplishmentsForReview($form);

        return DB::transaction(function () use ($form, $actor, $reason) {
            $form->data = $this->withReview($form, 'return', ['reason' => trim($reason), 'by' => $actor->id, 'at' => now()->toDateTimeString()]);
            $form->accomplishment_status = AccomplishmentStatus::Returned;
            $form->save();
            $this->revise($form, $actor, 'accomplishment returned');
            $this->notifyOwnerAndSupervisor($form, $actor, 'accomplishment_returned', "The rating of {$form->owner->name} was returned for revision: ".trim($reason), 'Your rating was returned for revision: '.trim($reason));

            return $form;
        });
    }

    private function assertAccomplishmentsForReview(PcrForm $form): void
    {
        if ($form->kind() !== FormKind::Ipcr || $form->accomplishment_status !== AccomplishmentStatus::ForApproval) {
            throw new RuntimeException('These accomplishments are not waiting for review.');
        }
    }

    /**
     * The form's data with the accomplishment review's `approval` or `return` replaced (the other is kept
     * as history until the next decision of its kind).
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>
     */
    private function withReview(PcrForm $form, string $kind, array $entry): array
    {
        $data = $form->data ?? [];
        $data['accomplishment_review'] = [...($data['accomplishment_review'] ?? []), $kind => $entry];

        return $data;
    }

    private function revise(PcrForm $form, User $actor, string $event): void
    {
        FormRevision::create([
            'pcr_form_id' => $form->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'status' => $form->status->value,
            'data' => $form->data,
            'created_at' => now(),
        ]);
    }

    /**
     * Keys of the columns that belong to the targets (including those entered in both views): they freeze with the plan.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<string>
     */
    private static function targetKeys(array $fields): array
    {
        return collect($fields)
            ->filter(fn ($f) => in_array(strtolower(str_replace('_', ' ', (string) ($f['entry_type'] ?? ''))), ['target', 'target & accomplishment', 'target and accomplishment'], true))
            ->pluck('field_key')->all();
    }

    /**
     * The ratee commits to the targets agreed with them (CSC MC 06, s. 2012: "commit to deliver and
     * agree to be rated"). The supervisor can submit the plan for approval only after this.
     */
    public function commit(PcrForm $form, User $actor): PcrForm
    {
        if ($form->kind() !== FormKind::Ipcr || ! in_array($form->status, [FormStatus::Draft, FormStatus::Returned], true)) {
            throw new RuntimeException('There is nothing to commit to on this form now.');
        }

        $this->signoff($form, 'commit', $actor);
        $this->revise($form, $actor, 'committed');

        if ($supervisor = $form->approverId()) {
            $this->notify($form, $supervisor, 'committed', "{$form->owner->name} committed to the IPCR targets. You can now submit them for approval.");
        }

        return $form;
    }

    /**
     * The ratee confirms the assessment was discussed with them ("Employee's assessment shall be
     * discussed by the supervisor with the concerned ratee prior to submission"). The accomplishments
     * can go to the Head of Office only after this.
     */
    public function acknowledge(PcrForm $form, User $actor): PcrForm
    {
        if (! $this->canEditAccomplishment($form)) {
            throw new RuntimeException('There is no assessment waiting to be discussed on this form.');
        }

        $this->signoff($form, 'discussed', $actor);
        $this->revise($form, $actor, 'assessment discussed');

        if ($supervisor = $form->approverId()) {
            $this->notify($form, $supervisor, 'discussed', "{$form->owner->name} confirmed the assessment was discussed with them. You can now submit the accomplishments.");
        }

        return $form;
    }

    private function signoff(PcrForm $form, string $name, User $actor): void
    {
        $data = $form->data ?? [];
        $data['signoffs'][$name] = ['by' => $actor->id, 'at' => now()->toDateTimeString()];
        $form->data = $data;
        $form->save();
    }

    /**
     * Tells the form's owner and, for an IPCR, the supervisor who prepared it (not the person who acted).
     */
    private function notifyOwnerAndSupervisor(PcrForm $form, User $actor, string $type, string $messageForSupervisor, string $messageForOwner): void
    {
        $this->notify($form, $form->user_id, $type, $messageForOwner);

        $supervisor = $form->kind() === FormKind::Ipcr ? $form->approverId() : null;

        if ($supervisor !== null && $supervisor !== $form->user_id && $supervisor !== $actor->id) {
            $this->notify($form, $supervisor, $type, $messageForSupervisor);
        }
    }

    public function approve(PcrForm $form, User $actor, ?string $comments = null): PcrForm
    {
        $this->assertCan($form, FormStatus::Approved);

        return DB::transaction(function () use ($form, $actor, $comments) {
            $form->data = [...($form->data ?? []), 'approval' => [
                'comments' => $comments,
                'by' => $actor->id,
                'at' => now()->toDateTimeString(),
            ]];
            $this->move($form, FormStatus::Approved, $actor, 'approved');
            $this->notifyOwnerAndSupervisor($form, $actor, 'approved', "The {$form->kind()->value} of {$form->owner->name} has been approved.", "Your {$form->kind()->value} has been approved.");

            return $form;
        });
    }

    public function returnForRevision(PcrForm $form, User $actor, string $reason): PcrForm
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Say what needs to change before returning the form.');
        }

        $this->assertCan($form, FormStatus::Returned);

        return DB::transaction(function () use ($form, $actor, $reason) {
            $form->data = [...($form->data ?? []), 'return' => [
                'reason' => trim($reason),
                'by' => $actor->id,
                'at' => now()->toDateTimeString(),
            ]];
            $this->move($form, FormStatus::Returned, $actor, 'returned');
            $this->notifyOwnerAndSupervisor($form, $actor, 'returned', "The {$form->kind()->value} of {$form->owner->name} was returned for revision: ".trim($reason), "Your {$form->kind()->value} was returned for revision: ".trim($reason));

            return $form;
        });
    }

    public function complete(PcrForm $form, User $actor): PcrForm
    {
        $this->assertCan($form, FormStatus::Completed);

        return DB::transaction(function () use ($form, $actor) {
            $form->form_template_version_id ??= $form->template->freeze()->id;
            $this->move($form, FormStatus::Completed, $actor, 'completed');
            $this->notify($form, $form->user_id, 'completed', "Your {$form->kind()->value} has been completed.");

            return $form;
        });
    }

    /** Moves the form out of the lists; an approved IPCR and a completed form stay. */
    public function archive(PcrForm $form, User $actor): void
    {
        $blocked = $form->kind() === FormKind::Ipcr ? FormStatus::Approved : FormStatus::Completed;

        if ($form->status === $blocked) {
            throw new RuntimeException("A {$blocked->label()} {$form->kind()->value} cannot be archived.");
        }

        $form->delete();
        AuditLog::record('form.archive', $form, user: $actor);
    }

    public function restore(PcrForm $form, User $actor): void
    {
        $form->restore();
        AuditLog::record('form.restore', $form, user: $actor);
    }

    /** Only a draft that nothing was cascaded from can be removed for good. */
    public function destroy(PcrForm $form, User $actor): void
    {
        if ($form->status !== FormStatus::Draft) {
            throw new RuntimeException('Only a draft can be permanently deleted.');
        }

        if ($form->children()->exists()) {
            throw new RuntimeException('A form with cascaded forms cannot be deleted.');
        }

        AuditLog::record('form.delete', $form, before: ['id' => $form->id, 'kind' => $form->kind()->value], user: $actor);
        $form->forceDelete();
    }

    public function notify(PcrForm $form, int $userId, string $type, string $message): PcrNotification
    {
        return PcrNotification::create([
            'pcr_form_id' => $form->id,
            'user_id' => $userId,
            'type' => $type,
            'message' => $message,
            'created_at' => now(),
        ]);
    }

    /** A snapshot of `$user` to name on a form, reusing the last one if nothing about them changed. */
    public function signatoryFor(User $user): Signatory
    {
        $last = Signatory::query()->where('user_id', $user->id)->latest('id')->first();

        if ($last && $last->name === $user->name && $last->position === $user->position && $last->office === $user->office) {
            return $last;
        }

        return Signatory::snapshotOf($user);
    }

    /** Moves the form to `$to` if its kind allows it from where it is, and records the revision. */
    public function move(PcrForm $form, FormStatus $to, User $actor, string $event): void
    {
        $this->assertCan($form, $to);

        $form->status = $to;
        $form->save();

        FormRevision::create([
            'pcr_form_id' => $form->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'status' => $to->value,
            'data' => $form->data,
            'created_at' => now(),
        ]);
    }

    public function assertCan(PcrForm $form, FormStatus $to): void
    {
        $allowed = $form->kind()->transitions()[$form->status->value] ?? [];

        if (! in_array($to->value, $allowed, true)) {
            throw new RuntimeException("A {$form->kind()->value} that is {$form->status->label()} cannot be made {$to->label()}.");
        }
    }

    private function assertEditable(PcrForm $form): void
    {
        if (! in_array($form->status, $form->kind()->editableStatuses(), true)) {
            throw new RuntimeException("A {$form->kind()->value} that is {$form->status->label()} cannot be edited.");
        }
    }

    /**
     * The content keeps only what the form's functions and `comments` allow, and every row that
     * was cascaded to this form keeps the values the parent set in the template's cascadable columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function keepLockedColumns(PcrForm $form, array $data): array
    {
        $existing = $form->data ?? [];
        $locked = collect($form->schema()['fields'] ?? [])->where('cascadable', true)->pluck('field_key')->all();
        $out = [];

        foreach (FormFunction::activeKeys() as $key) {
            $current = collect($existing[$key] ?? [])->filter(fn ($row) => is_array($row))
                ->keyBy(fn ($row) => $row['__origin_row_ref'] ?? null);
            $rows = [];

            foreach ($data[$key] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $ref = $row['__origin_row_ref'] ?? null;
                $original = $ref !== null ? $current->get($ref) : null;

                if ($original !== null) {
                    foreach ([...$locked, '__origin_row_ref', '__locked_from_parent', '__origin_form_id', '__origin_section', '__origin_index'] as $column) {
                        if (array_key_exists($column, $original)) {
                            $row[$column] = $original[$column];
                        }
                    }
                } else {
                    // A row the person added themselves cannot claim to come from a cascade.
                    foreach (['__origin_row_ref', '__locked_from_parent', '__origin_form_id', '__origin_section', '__origin_index'] as $column) {
                        unset($row[$column]);
                    }
                }

                $rows[] = $row;
            }

            // A cascaded row cannot be dropped by leaving it out.
            foreach ($current as $ref => $row) {
                if ($ref !== '' && ! collect($rows)->contains(fn ($r) => ($r['__origin_row_ref'] ?? null) === $ref)) {
                    $rows[] = $row;
                }
            }

            $out[$key] = $rows;
        }

        // Header fields: the template's form-level inputs live at the root of the data.
        foreach ($form->schema()['header_fields'] ?? [] as $header) {
            $key = $header['field_key'];

            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            } elseif (array_key_exists($key, $existing)) {
                $out[$key] = $existing[$key];
            }
        }

        $out['comments'] = isset($data['comments']) ? (string) $data['comments'] : ($existing['comments'] ?? '');

        // The review trail is the workflow's, never the browser's.
        foreach (['approval', 'return', 'suggestions', 'accomplishment_review', 'signoffs'] as $trail) {
            if (isset($existing[$trail])) {
                $out[$trail] = $existing[$trail];
            }
        }

        return $out;
    }

    /**
     * The rows of a form's content: what the ratee commits to.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function targets(array $data): array
    {
        return collect(FormFunction::activeKeys())->mapWithKeys(fn (string $key) => [$key => array_values($data[$key] ?? [])])->all();
    }

    private function rowCount(PcrForm $form): int
    {
        return collect(FormFunction::activeKeys())->sum(fn (string $key) => count($form->data[$key] ?? []));
    }
}
