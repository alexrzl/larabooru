<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostFile>
 */
class PostFileFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'type' => PostFile::TYPE_ORIGINAL,
            'disk' => 'media',
            'path' => 'posts/'.fake()->uuid().'.jpg',
            'width' => 1920,
            'height' => 1080,
            'size' => fake()->numberBetween(1024, 5_000_000),
            'crc32' => fake()->numberBetween(1, 4_000_000_000),
            'metadata' => null,
            'created_at' => now(),
        ];
    }

    /**
     * Превью-картинка.
     */
    public function preview(): static
    {
        return $this->state(fn (): array => [
            'type' => PostFile::TYPE_PREVIEW,
            'path' => 'posts/previews/'.fake()->uuid().'.webp',
        ]);
    }

    /**
     * Sample (для видео — WebM-транскод).
     */
    public function sample(): static
    {
        return $this->state(fn (): array => [
            'type' => PostFile::TYPE_SAMPLE,
            'path' => 'posts/samples/'.fake()->uuid().'.webm',
        ]);
    }
}
