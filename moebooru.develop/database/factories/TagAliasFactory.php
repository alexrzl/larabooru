<?php

namespace Database\Factories;

use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TagAlias>
 */
class TagAliasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'alias_id' => Tag::factory(),
            'is_pending' => true,
            'creator_id' => User::factory(),
            'reason' => fake()->optional()->sentence(),
            'created_at' => now(),
        ];
    }

    /**
     * Подтверждённый алиас.
     */
    public function approved(): static
    {
        return $this->state(fn (): array => ['is_pending' => false]);
    }
}
