<?php

namespace Database\Factories;

use App\Models\Tag;
use App\Models\TagImplication;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TagImplication>
 */
class TagImplicationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'predicate_id' => Tag::factory(),
            'consequent_id' => Tag::factory(),
            'is_pending' => true,
            'creator_id' => User::factory(),
            'reason' => fake()->optional()->sentence(),
            'created_at' => now(),
        ];
    }

    /**
     * Подтверждённая импликация.
     */
    public function approved(): static
    {
        return $this->state(fn (): array => ['is_pending' => false]);
    }
}
