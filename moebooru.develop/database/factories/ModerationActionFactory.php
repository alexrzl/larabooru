<?php

namespace Database\Factories;

use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModerationAction>
 */
class ModerationActionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory(),
            'action' => 'post.flag',
            'subject_type' => null,
            'subject_id' => null,
            'reason' => fake()->sentence(),
            'metadata' => null,
            'created_at' => now(),
        ];
    }

    /**
     * Действие над постом (полиморфная ссылка; в БД — имя таблицы, morph map).
     */
    public function forPost(): static
    {
        return $this->state(fn (): array => [
            'subject_type' => 'posts',
            'subject_id' => Post::factory(),
        ]);
    }
}
