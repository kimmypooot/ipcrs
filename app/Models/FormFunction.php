<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A function a form is divided into (core, support, strategic) and how much
 * it weighs in the final rating. `locked_weights` maps the number of active
 * functions to a fixed share, e.g. core is 0.8 when two functions are active
 * and 0.6 when three are; a function without one shares what is left equally.
 */
#[Fillable(['key', 'name', 'locked_weights', 'is_required', 'is_active', 'sort_order'])]
class FormFunction extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['locked_weights' => 'array', 'is_required' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * @param  Builder<FormFunction>  $query
     * @return Builder<FormFunction>
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** @return list<string> */
    public static function activeKeys(): array
    {
        return self::query()->active()->pluck('key')->all();
    }
}
