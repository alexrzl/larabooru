<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostFrame;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostFrame>
 */
class PostFrameFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'frame_index' => fake()->numberBetween(1, 60),
            'is_active' => true,
            'file_path' => 'posts/frames/'.fake()->uuid().'.webp',
            'width' => 1280,
            'height' => 720,
        ];
    }
}
