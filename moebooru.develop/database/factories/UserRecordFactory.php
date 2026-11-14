<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserRecord>
 */
class UserRecordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reported_by' => User::factory(),
            'is_positive' => true,
            'body' => fake()->sentence(),
            'created_at' => now(),
        ];
    }

    /**
     * Отрицательная запись.
     */
    public function negative(): static
    {
        return $this->state(fn (): array => [
            'is_positive' => false,
        ]);
    }
}
