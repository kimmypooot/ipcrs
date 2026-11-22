<?php

namespace Database\Factories;

use App\Enums\FormKind;
use App\Enums\FormStatus;
use App\Models\FormTemplate;
use App\Models\FormType;
use App\Models\PcrForm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PcrForm>
 */
class PcrFormFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_template_id' => fn () => self::templateFor(FormKind::Ipcr)->id,
            'user_id' => User::factory(),
            'period_name' => 'Annual',
            'period_start' => now()->startOfYear()->toDateString(),
            'period_end' => now()->endOfYear()->toDateString(),
            'status' => FormStatus::Draft,
            'data' => [],
        ];
    }

    public function ofKind(FormKind $kind): static
    {
        return $this->state(fn () => ['form_template_id' => self::templateFor($kind)->id]);
    }

    public function status(FormStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }

    /**
     * The active template of a kind, made on first use with the columns every real one has.
     */
    public static function templateFor(FormKind $kind): FormTemplate
    {
        $type = FormType::forKind($kind);

        return FormTemplate::query()->where('form_type_id', $type->id)->where('is_active', true)->first()
            ?? FormTemplate::create([
                'form_type_id' => $type->id,
                'name' => "{$kind->value} test layout",
                'is_active' => true,
                'schema' => [
                    'fields' => [
                        ['field_key' => 'cpi_label', 'label' => 'Output', 'data_type' => 'text', 'active' => true, 'entry_type' => 'target', 'cascadable' => true],
                        ['field_key' => 'measure', 'label' => 'Success indicator', 'data_type' => 'text', 'active' => true, 'entry_type' => 'target & accomplishment', 'cascadable' => true],
                        ['field_key' => 'accomplishment', 'label' => 'Actual accomplishment', 'data_type' => 'string', 'active' => true, 'entry_type' => 'accomplishment', 'cascadable' => false],
                        ['field_key' => 'rating', 'label' => 'Rating', 'data_type' => 'field_group', 'active' => true, 'entry_type' => 'accomplishment', 'cascadable' => false, 'sub_fields' => [
                            ['field_key' => 'quality', 'label' => 'Q', 'data_type' => 'int', 'active' => true],
                            ['field_key' => 'efficiency', 'label' => 'E', 'data_type' => 'int', 'active' => true],
                            ['field_key' => 'timeliness', 'label' => 'T', 'data_type' => 'int', 'active' => true],
                            ['field_key' => 'average', 'label' => 'A', 'data_type' => 'calculated', 'active' => true, 'formula' => null],
                        ]],
                    ],
                    'header_fields' => [],
                ],
            ]);
    }
}
