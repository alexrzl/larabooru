<?php

namespace Database\Factories;

use App\Models\Post;
use App\Models\PostFile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'source' => fake()->optional()->url(),
            'md5' => fake()->md5(),
            'file_ext' => 'jpg',
            'file_size' => fake()->numberBetween(1024, 5_000_000),
            'width' => 1920,
            'height' => 1080,
            'rating' => Post::RATING_SAFE,
            'status' => Post::STATUS_ACTIVE,
            'visibility' => Post::VISIBILITY_PUBLIC,
            'parent_id' => null,
            'has_children' => false,
            'score' => 0,
            'favorites_count' => 0,
            'is_warehoused' => false,
            'tags_string' => '',
            'tags_array' => [],
            'frames_count' => null,
        ];
    }

    /**
     * Пост в статусе `pending`.
     */
    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => Post::STATUS_PENDING]);
    }

    /**
     * Пост, отправленный на модерацию.
     */
    public function flagged(): static
    {
        return $this->state(fn (): array => ['status' => Post::STATUS_FLAGGED]);
    }

    /**
     * Скрыт из листингов, но доступен по прямой ссылке (ADR-0020).
     */
    public function unlisted(): static
    {
        return $this->state(fn (): array => ['visibility' => Post::VISIBILITY_UNLISTED]);
    }

    /**
     * Виден только автору и стаффу (ADR-0020).
     */
    public function private(): static
    {
        return $this->state(fn (): array => ['visibility' => Post::VISIBILITY_PRIVATE]);
    }

    /**
     * Пост с массивом тегов (формат БД — ADR-0010: нижний регистр, `_`, порядок по категориям).
     *
     * @param  list<string>  $tags
     */
    public function withTags(array $tags): static
    {
        return $this->state(fn (): array => [
            'tags_array' => $tags,
            'tags_string' => implode(' ', $tags),
        ]);
    }

    /**
     * Пост с артефактами в `post_files`: original, preview, sample (пути по ADR-0019).
     */
    public function withFiles(): static
    {
        return $this->afterCreating(function (Post $post): void {
            $this->createImageArtifacts($post);
        });
    }

    /**
     * Видео-пост: оригинал `.mp4`, кадр-обложка `.jpg`, WebM-сэмпл (ADR-0008, ADR-0019).
     */
    public function withVideo(): static
    {
        return $this->state(fn (): array => [
            'file_ext' => 'mp4',
            'file_size' => fake()->numberBetween(1_000_000, 50_000_000),
        ])->afterCreating(function (Post $post): void {
            $base = (string) $post->md5;

            $this->createPostFile($post, PostFile::TYPE_ORIGINAL, $this->originalPath($post), $post->width, $post->height);
            $this->createPostFile($post, PostFile::TYPE_PREVIEW, "previews/{$base}/{$base}-preview.jpg");
            $this->createPostFile($post, PostFile::TYPE_SAMPLE, "samples/{$base}/{$base}-sample.webm");
        });
    }

    /**
     * Артефакты изображения: оригинал, превью и сэмпл-конверсия (ADR-0019).
     */
    private function createImageArtifacts(Post $post): void
    {
        $base = (string) $post->md5;

        $this->createPostFile($post, PostFile::TYPE_ORIGINAL, $this->originalPath($post), $post->width, $post->height);
        $this->createPostFile($post, PostFile::TYPE_PREVIEW, "previews/{$base}/{$base}-preview.webp");
        $this->createPostFile($post, PostFile::TYPE_SAMPLE, "previews/{$base}/{$base}-sample.webp");
    }

    private function createPostFile(Post $post, string $type, string $path, ?int $width = null, ?int $height = null): void
    {
        PostFile::factory()->for($post)->create([
            'type' => $type,
            'path' => $path,
            'width' => $width,
            'height' => $height,
        ]);
    }

    /**
     * Путь оригинала: `originals/{YYYY}/{MM}/{md5}.{ext}` (ADR-0019).
     */
    private function originalPath(Post $post): string
    {
        $moment = $post->created_at ?? now();

        return sprintf(
            'originals/%s/%s/%s.%s',
            $moment->format('Y'),
            $moment->format('m'),
            (string) $post->md5,
            (string) $post->file_ext,
        );
    }
}
