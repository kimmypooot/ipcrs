<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pcr_form_id', 'user_id', 'type', 'message', 'read_at', 'created_at', 'legacy_id'])]
class PcrNotification extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<PcrForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(PcrForm::class, 'pcr_form_id')->withTrashed();
    }

    /**
     * @param  Builder<PcrNotification>  $query
     * @return Builder<PcrNotification>
     */
    public function scopeUnread($query)
    {
        return $query->whereNull('read_at');
    }
}
