<?php

namespace Database\Factories;

use App\Models\Comment;
use App\Models\CommentFragment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommentFragment>
 */
class CommentFragmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'comment_id' => Comment::factory(),
            'source_lang' => 'en',
            'target_lang' => 'ru',
            'body' => fake()->sentence(),
        ];
    }
}
