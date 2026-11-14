<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'user_id' => User::factory(),
            'body' => fake()->sentence(),
            'ip_addr' => fake()->ipv4(),
            'is_spam' => false,
            'created_at' => now(),
        ];
    }

    /**
     * Помеченный как спам.
     */
    public function spam(): static
    {
        return $this->state(fn (): array => ['is_spam' => true]);
    }
}
