<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'imis_user_id' => fake()->unique()->numberBetween(1, 1_000_000),
            'username' => fake()->unique()->userName(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => UserRole::Staff,
            'position' => 'Administrative Officer',
            'office' => 'Leyte Field Office',
            'office_code' => 'LEY',
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Admin]);
    }

    public function management(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::Management, 'office' => 'Office of the Regional Director']);
    }

    public function unitHead(): static
    {
        return $this->state(fn (array $attributes) => ['role' => UserRole::UnitHead]);
    }

    /** A member of the Performance Management Team committee in IMIS (any role). */
    public function pmt(): static
    {
        return $this->state(fn (array $attributes) => ['pmt_member' => true]);
    }

    public function inOffice(string $office): static
    {
        return $this->state(fn (array $attributes) => ['office' => $office]);
    }
}
