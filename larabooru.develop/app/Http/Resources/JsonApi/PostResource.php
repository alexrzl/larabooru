<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Post;
use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;

/**
 * Пост, краткая карточка для сетки (TZ_DEVELOPER.md 10.3: `ulid`, `preview_url`,
 * `sample_url`, `width`, `height`, `rating`, `score`, `tags` (string[]),
 * `is_favorited`, `file_ext`).
 *
 * Медиа-URL строятся из `post_files` (ADR-0019) и ведут на `GET /media/{path}`,
 * который учитывает видимость поста (ADR-0020).
 */
class PostResource extends JsonApiResource
{
    public function type(): string
    {
        return 'posts';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Post $post */
        $post = $this->resource;

        return [
            // Числовой id — канонический адрес поста (`/posts/{id}`).
            'id' => (int) $post->getKey(),
            'ulid' => $post->ulid,
            'preview_url' => MediaUrl::preview($post),
            'sample_url' => MediaUrl::sample($post),
            'width' => $post->width,
            'height' => $post->height,
            'rating' => $post->rating,
            'score' => $post->score,
            'tags' => $post->tags_array ?? [],
            'is_favorited' => $this->isFavorited($request, $post),
            'file_ext' => $post->file_ext,
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return ['user' => UserResource::class];
    }

    private function isFavorited(Request $request, Post $post): bool
    {
        $user = $request->user();

        if ($user === null) {
            return false;
        }

        if ($post->relationLoaded('favorites')) {
            return $post->favorites->contains('user_id', $user->id);
        }

        return $post->favorites()->where('user_id', $user->id)->exists();
    }
}
