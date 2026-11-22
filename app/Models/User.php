<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A staff member, as IMIS last described them. A stub: created and rewritten
 * from IMIS at each sign-in (ImisSsoController) and never given a password.
 */
#[Fillable(['imis_user_id', 'username', 'name', 'email', 'role', 'pmt_member', 'pmt_position', 'position', 'office', 'office_code', 'photo_url', 'last_login_at'])]
#[Hidden(['remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'imis_user_id' => 'integer',
            'role' => UserRole::class,
            'pmt_member' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /** Whether IMIS lists them on the Performance Management Team: they can see every form and rating, and change none. */
    public function isPmt(): bool
    {
        return (bool) $this->pmt_member;
    }

    /**
     * What they are on the Performance Management Team, as IMIS's committee writes it ("Secretariat, Alternate");
     * "PMT member" when the committee gives no position. Null for anyone not on the team.
     */
    public function pmtPosition(): ?string
    {
        return $this->isPmt() ? (filled($this->pmt_position) ? $this->pmt_position : 'PMT member') : null;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** Whether their role is at least `$role` (admin > management > unit head > staff). */
    public function atLeast(UserRole $role): bool
    {
        return $this->role->level() >= $role->level();
    }

    /**
     * @return HasMany<PcrForm, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(PcrForm::class);
    }

    /**
     * @return HasMany<PcrNotification, $this>
     */
    public function pcrNotifications(): HasMany
    {
        return $this->hasMany(PcrNotification::class);
    }
}
