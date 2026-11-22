<?php

namespace App\Enums;

/**
 * The four forms, from the office down to one person.
 */
enum FormKind: string
{
    case Opcr = 'OPCR';
    case Dpcr = 'DPCR';
    case Fopcr = 'FOPCR';
    case Ipcr = 'IPCR';

    public function level(): int
    {
        return match ($this) {
            self::Opcr => 3,
            self::Dpcr, self::Fopcr => 2,
            self::Ipcr => 1,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Opcr => 'Office Performance Commitment and Review',
            self::Dpcr => 'Division Performance Commitment and Review',
            self::Fopcr => 'Field Office Performance Commitment and Review',
            self::Ipcr => 'Individual Performance Commitment and Review',
        };
    }

    /** Whether the form goes to a reviewer for approval (an OPCR is only cascaded, then completed). */
    public function needsApproval(): bool
    {
        return $this !== self::Opcr;
    }

    /** Whether it is handed down to the next level. */
    public function cascades(): bool
    {
        return $this !== self::Ipcr;
    }

    /** The kinds this one cascades into. */
    public function childKinds(): array
    {
        return match ($this) {
            self::Opcr => [self::Dpcr, self::Fopcr],
            self::Dpcr, self::Fopcr => [self::Ipcr],
            self::Ipcr => [],
        };
    }

    /**
     * The statuses a form of this kind may move between.
     *
     * @return array<string, list<string>>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Opcr => [
                'draft' => ['cascaded'],
                'cascaded' => ['completed'],
            ],
            self::Dpcr, self::Fopcr => [
                'draft' => ['cascaded', 'for_approval'],
                'cascaded' => ['for_approval', 'completed'],
                'for_approval' => ['approved', 'returned'],
                'returned' => ['for_approval', 'approved'],
                'approved' => ['completed'],
            ],
            self::Ipcr => [
                'draft' => ['for_approval'],
                'returned' => ['for_approval'],
                'for_approval' => ['returned', 'approved'],
            ],
        };
    }

    /** The statuses in which the owner may still edit the form. */
    public function editableStatuses(): array
    {
        return match ($this) {
            self::Opcr => [FormStatus::Draft, FormStatus::Cascaded],
            self::Dpcr, self::Fopcr => [FormStatus::Draft, FormStatus::Cascaded, FormStatus::Returned],
            self::Ipcr => [FormStatus::Draft, FormStatus::Returned],
        };
    }
}
