<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The layout of one kind of form: `schema` is `{fields: [...], header_fields: [...]}`
 * (see App\Support\Pcr\Schema). One template per kind is active; new forms use it.
 */
#[Fillable(['form_type_id', 'name', 'schema', 'is_active', 'created_by', 'legacy_id'])]
class FormTemplate extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['schema' => 'array', 'is_active' => 'boolean'];
    }

    /**
     * @return BelongsTo<FormType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(FormType::class, 'form_type_id');
    }

    /**
     * @return HasMany<PcrForm, $this>
     */
    public function forms(): HasMany
    {
        return $this->hasMany(PcrForm::class);
    }

    /**
     * @return HasMany<FormTemplateVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(FormTemplateVersion::class);
    }

    /** The frozen copy of the current schema, reused while the schema has not changed. */
    public function freeze(): FormTemplateVersion
    {
        $latest = $this->versions()->latest('id')->first();

        if ($latest && $latest->schema == $this->schema && $latest->name === $this->name) {
            return $latest;
        }

        return $this->versions()->create([
            'form_type_id' => $this->form_type_id,
            'name' => $this->name,
            'schema' => $this->schema,
        ]);
    }
}
