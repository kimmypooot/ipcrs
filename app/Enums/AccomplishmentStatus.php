<?php

namespace App\Enums;

/**
 * Where an IPCR's accomplishments stand, once its plan is approved. Separate from
 * FormStatus: the plan stays approved whatever happens here.
 */
enum AccomplishmentStatus: string
{
    case Draft = 'draft';
    case ForApproval = 'for_approval';
    case Returned = 'returned';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Not submitted',
            self::ForApproval => 'For approval',
            self::Returned => 'Returned',
            self::Approved => 'Approved',
        };
    }

    /** The statuses the owner may still edit accomplishments in. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Returned;
    }
}
