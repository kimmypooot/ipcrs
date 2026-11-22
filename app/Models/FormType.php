<?php

namespace App\Models;

use App\Enums\FormKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'level', 'legacy_id'])]
class FormType extends Model
{
    public $timestamps = false;

    public function kind(): FormKind
    {
        return FormKind::from($this->code);
    }

    /**
     * @return HasMany<FormTemplate, $this>
     */
    public function templates(): HasMany
    {
        return $this->hasMany(FormTemplate::class);
    }

    public static function forKind(FormKind $kind): self
    {
        return self::firstOrCreate(['code' => $kind->value], ['name' => $kind->label(), 'level' => $kind->level()]);
    }
}
