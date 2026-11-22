<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The Professional Development Plan (CSC MC No. 06, s. 2012, Annex K) of an employee whose final
 * rating is Unsatisfactory or Poor: what is to be improved, by when, and how it is going.
 */
#[Fillable(['pcr_form_id', 'aim', 'objective', 'target_date', 'review_date', 'achieved_date', 'task', 'outcome', 'comments', 'next_step', 'notice_given_on', 'created_by'])]
class DevelopmentPlan extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['target_date' => 'date', 'review_date' => 'date', 'achieved_date' => 'date', 'notice_given_on' => 'date'];
    }

    /**
     * @return BelongsTo<PcrForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(PcrForm::class, 'pcr_form_id')->withTrashed();
    }
}
