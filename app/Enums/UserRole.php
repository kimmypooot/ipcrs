<?php

namespace App\Enums;

/**
 * A person's IPCRS role. The values are the `application_roles.code` IMIS
 * sends at sign-in; IMIS is the only place they are granted.
 */
enum UserRole: string
{
    /** Runs the system: form templates, function weights, standards. */
    case Admin = 'admin';

    /** The Regional Director's level: owns the OPCR and reads everything. */
    case Management = 'management';

    /** Heads a division or field office: owns a DPCR / FOPCR and reviews staff IPCRs. */
    case UnitHead = 'unit_head';

    /** Files an IPCR. */
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Management => 'Management',
            self::UnitHead => 'Unit Head',
            self::Staff => 'Staff',
        };
    }

    /** Higher roles inherit what lower ones may do (the legacy hierarchy). */
    public function level(): int
    {
        return match ($this) {
            self::Staff => 1,
            self::UnitHead => 2,
            self::Management => 3,
            self::Admin => 9,
        };
    }
}
