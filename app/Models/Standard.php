<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the Summary of Standards: a strategic objective, an indicator
 * and a target people pick from while writing a form.
 */
#[Fillable(['strategic_objective', 'indicator', 'target', 'is_active', 'legacy_id'])]
class Standard extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
