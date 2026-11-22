<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the Performance Monitoring and Coaching Journal (CSC MC No. 06, s. 2012, Annex H):
 * a monitoring or coaching activity, how it was done (one-on-one meeting, group meeting, memo or
 * another way) and when, in a quarter of the year.
 */
#[Fillable(['user_id', 'ratee_id', 'year', 'quarter', 'activity', 'mechanism', 'mechanism_other', 'held_on', 'remarks', 'noted_by'])]
class CoachingEntry extends Model
{
    public const ACTIVITIES = ['monitoring' => 'Monitoring', 'coaching' => 'Coaching'];

    public const MECHANISMS = ['one_on_one' => 'One-on-one meeting', 'group' => 'Group meeting', 'memo' => 'Memo', 'other' => 'Others'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['held_on' => 'date', 'year' => 'integer', 'quarter' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function conductor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function ratee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ratee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function notedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'noted_by');
    }

    /** The quarter of the year a date falls in. */
    public static function quarterOf(\DateTimeInterface $date): int
    {
        return (int) ceil(((int) $date->format('n')) / 3);
    }
}
