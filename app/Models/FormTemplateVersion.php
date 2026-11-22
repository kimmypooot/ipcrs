<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A template as it was when a form was frozen to it. Rows are only ever added.
 */
#[Fillable(['form_template_id', 'form_type_id', 'name', 'schema', 'snapshot_at', 'legacy_id'])]
class FormTemplateVersion extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['schema' => 'array', 'snapshot_at' => 'datetime'];
    }
}
