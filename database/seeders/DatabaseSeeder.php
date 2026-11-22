<?php

namespace Database\Seeders;

use App\Enums\FormKind;
use App\Models\FormFunction;
use App\Models\FormType;
use Illuminate\Database\Seeder;

/**
 * The few rows the forms cannot exist without: the four form kinds and the
 * three functions with their weights. Form layouts (templates) and everything
 * else come from `php artisan ipcrs:import-legacy` or an administrator.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (FormKind::cases() as $kind) {
            FormType::forKind($kind);
        }

        $functions = [
            ['key' => 'core', 'name' => 'Core', 'locked_weights' => ['2' => 0.8, '3' => 0.6], 'is_required' => true, 'sort_order' => 1],
            ['key' => 'support', 'name' => 'Support', 'locked_weights' => null, 'is_required' => false, 'sort_order' => 2],
            ['key' => 'strategic', 'name' => 'Strategic', 'locked_weights' => null, 'is_required' => true, 'sort_order' => 3],
        ];

        foreach ($functions as $function) {
            FormFunction::updateOrCreate(['key' => $function['key']], $function + ['is_active' => true]);
        }
    }
}
