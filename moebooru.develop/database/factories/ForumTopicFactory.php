<?php

namespace Database\Factories;

use App\Models\ForumTopic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ForumTopic>
 */
class ForumTopicFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'creator_id' => User::factory(),
            'is_sticky' => false,
            'is_locked' => false,
            'response_count' => 0,
            'created_at' => now(),
        ];
    }

    /**
     * Закреплённая и закрытая тема.
     */
    public function sticky(): static
    {
        return $this->state(fn (): array => [
            'is_sticky' => true,
            'is_locked' => true,
        ]);
    }
}
