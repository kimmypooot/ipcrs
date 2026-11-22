<?php

namespace App\Enums;

enum FormStatus: string
{
    case Draft = 'draft';
    case Cascaded = 'cascaded';
    case ForApproval = 'for_approval';
    case Returned = 'returned';
    case Approved = 'approved';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Cascaded => 'Cascaded',
            self::ForApproval => 'For approval',
            self::Returned => 'Returned',
            self::Approved => 'Approved',
            self::Completed => 'Completed',
        };
    }
}
