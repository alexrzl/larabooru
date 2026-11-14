<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostTagHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostTagHistory>
 */
class PostTagHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'user_id' => User::factory(),
            'tags_before' => [],
            'tags_after' => ['1girl'],
            'created_at' => now(),
        ];
    }
}
