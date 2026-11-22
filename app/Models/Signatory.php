<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person named on a form (supervisor, agency head, office head) as they
 * were then: changing someone's position in IMIS must not rewrite a form
 * already signed. `user_id` is empty for an outsider with no account.
 */
#[Fillable(['user_id', 'name', 'position', 'office', 'snapshot_at', 'legacy_user_record_id', 'legacy_guest_id'])]
class Signatory extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['snapshot_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** A fresh snapshot of `$user` as they are now. */
    public static function snapshotOf(User $user): self
    {
        return self::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'position' => $user->position,
            'office' => $user->office,
            'snapshot_at' => now(),
        ]);
    }
}
