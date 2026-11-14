<?php

namespace Database\Factories;

use App\Models\Pool;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pool>
 */
class PoolFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->optional()->sentence(),
            'user_id' => User::factory(),
            'is_public' => true,
            'post_count' => 0,
        ];
    }

    /**
     * Приватный пул.
     */
    public function private(): static
    {
        return $this->state(fn (): array => ['is_public' => false]);
    }
}
