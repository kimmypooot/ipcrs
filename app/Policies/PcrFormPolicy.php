<?php

namespace App\Policies;

use App\Enums\AccomplishmentStatus;
use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Enums\UserRole;
use App\Models\PcrForm;
use App\Models\User;

/**
 * Who may do what to a form, following CSC MC No. 06, s. 2012 (SPMS).
 *
 * An OPCR / DPCR / FOPCR belongs to the head who commits to it. An IPCR is different: it is
 * never made by the employee. The unit head (the immediate supervisor) cascades it from their own
 * DPCR / FOPCR, prepares its targets, and later rates the accomplishments from the records
 * ("there is no need for self rating"). The employee (the ratee) commits to the targets and
 * confirms the assessment was discussed with them; the Head of Office approves the plan and gives
 * the final rating.
 *
 * State rules (is the form in the right status?) are repeated here so a button is only offered when
 * the move would work; Workflow enforces them again.
 */
class PcrFormPolicy
{
    public function view(User $user, PcrForm $form): bool
    {
        if ($user->atLeast(UserRole::Management) || $user->isPmt()) {
            return true;
        }

        if ($form->user_id === $user->id || $form->approverId() === $user->id || $form->headOfOfficeId() === $user->id) {
            return true;
        }

        // Anyone who owns a form further up the cascade this one came down.
        for ($parent = $form->parent; $parent !== null; $parent = $parent->parent) {
            if ($parent->user_id === $user->id) {
                return true;
            }
        }

        return false;
    }

    /**
     * Starting a form of `$kind`: a DPCR / FOPCR for a unit head, an OPCR for management. An IPCR
     * is only ever created by cascading a unit head's DPCR / FOPCR, never by anyone directly.
     */
    public function create(User $user, ?FormKind $kind = null): bool
    {
        return match ($kind) {
            FormKind::Opcr => $user->atLeast(UserRole::Management),
            FormKind::Dpcr, FormKind::Fopcr => $user->atLeast(UserRole::UnitHead),
            FormKind::Ipcr => false,
            default => true,
        };
    }

    /** Editing the plan: the owner of an OPCR / DPCR / FOPCR, the supervisor of an IPCR. */
    public function update(User $user, PcrForm $form): bool
    {
        return $this->preparer($user, $form)
            && in_array($form->status, $form->kind()->editableStatuses(), true);
    }

    /** The edit page: the plan while it is editable, or accomplishments once the plan is approved. */
    public function edit(User $user, PcrForm $form): bool
    {
        return $this->update($user, $form) || $this->editAccomplishment($user, $form);
    }

    /** Entering accomplishments and ratings: the IPCR's supervisor, after the plan is approved. */
    public function editAccomplishment(User $user, PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            && $this->preparer($user, $form)
            && $form->status === FormStatus::Approved
            && $form->accomplishment_status->isEditable();
    }

    /** The ratee's commitment to the targets agreed with them (before the plan goes for approval). */
    public function commit(User $user, PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            && $form->user_id === $user->id
            && in_array($form->status, [FormStatus::Draft, FormStatus::Returned], true)
            && $form->signoff('commit') === null;
    }

    /** The ratee confirming the assessment was discussed with them, before the final rating is submitted. */
    public function acknowledge(User $user, PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            && $form->user_id === $user->id
            && $form->status === FormStatus::Approved
            && $form->accomplishment_status->isEditable()
            && $form->signoff('discussed') === null;
    }

    public function submit(User $user, PcrForm $form): bool
    {
        if ($form->kind() === FormKind::Ipcr) {
            // The supervisor submits it once the ratee has committed.
            return $this->preparer($user, $form)
                && in_array($form->status, [FormStatus::Draft, FormStatus::Returned], true)
                && $form->signoff('commit') !== null;
        }

        return $form->user_id === $user->id
            && $form->kind()->needsApproval()
            && in_array($form->status, [FormStatus::Draft, FormStatus::Returned, FormStatus::Cascaded], true);
    }

    /** Sending the rated accomplishments to the Head of Office, once discussed with the ratee. */
    public function submitAccomplishment(User $user, PcrForm $form): bool
    {
        return $this->editAccomplishment($user, $form) && $form->signoff('discussed') !== null;
    }

    public function approve(User $user, PcrForm $form): bool
    {
        return $form->status === FormStatus::ForApproval && $this->approves($user, $form);
    }

    public function return(User $user, PcrForm $form): bool
    {
        return $this->approve($user, $form);
    }

    /** The Head of Office giving the final rating. */
    public function approveAccomplishment(User $user, PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            && $form->accomplishment_status === AccomplishmentStatus::ForApproval
            && $this->approves($user, $form);
    }

    public function returnAccomplishment(User $user, PcrForm $form): bool
    {
        return $this->approveAccomplishment($user, $form);
    }

    /** The supervisor keeps the Professional Development Plan of a final rating below Satisfactory. */
    public function manageDevelopmentPlan(User $user, PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            && $this->preparer($user, $form)
            && ($form->needsDevelopmentPlan() || $form->developmentPlan()->exists());
    }

    public function cascade(User $user, PcrForm $form): bool
    {
        $allowed = $form->kind() === FormKind::Opcr ? [FormStatus::Draft] : [FormStatus::Draft, FormStatus::Cascaded];

        return $form->user_id === $user->id
            && $form->kind()->cascades()
            && in_array($form->status, $allowed, true)
            && ! $form->children()->exists();
    }

    public function recascade(User $user, PcrForm $form): bool
    {
        return $form->user_id === $user->id
            && $form->kind()->cascades()
            && $form->status === FormStatus::Cascaded
            && $form->children()->exists();
    }

    public function complete(User $user, PcrForm $form): bool
    {
        return ($form->user_id === $user->id || $user->atLeast(UserRole::Management))
            && in_array($form->status->value, array_keys(array_filter(
                $form->kind()->transitions(),
                fn (array $to) => in_array('completed', $to, true),
            )), true);
    }

    public function archive(User $user, PcrForm $form): bool
    {
        return $this->manages($user, $form) && ! $form->trashed();
    }

    public function restore(User $user, PcrForm $form): bool
    {
        return $this->manages($user, $form) && $form->trashed();
    }

    public function delete(User $user, PcrForm $form): bool
    {
        return $this->manages($user, $form) && $form->status === FormStatus::Draft;
    }

    /** Who prepares the form: its owner, or for an IPCR the supervisor it was cascaded by. */
    private function preparer(User $user, PcrForm $form): bool
    {
        return $form->kind() === FormKind::Ipcr
            ? $form->approverId() === $user->id
            : $form->user_id === $user->id;
    }

    /**
     * Who approves it: the Head of Office for an IPCR (or management); for the other forms the
     * person it was cascaded from or the supervisor named, and management for a unit's form.
     */
    private function approves(User $user, PcrForm $form): bool
    {
        if ($form->kind() === FormKind::Ipcr) {
            return $form->headOfOfficeId() === $user->id || $user->atLeast(UserRole::Management);
        }

        return $form->approverId() === $user->id || $user->atLeast(UserRole::Management);
    }

    private function manages(User $user, PcrForm $form): bool
    {
        return $this->preparer($user, $form) || $user->isAdmin();
    }
}
