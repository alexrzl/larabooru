<?php

namespace App\Http\Resources\JsonApi;

use App\Models\ForumPost;
use Illuminate\Http\Request;

/**
 * Сообщение форума (TZ_DEVELOPER.md 7.2: `/api/v1/forum_posts`; AI-Фаза 5).
 */
final class ForumPostResource extends JsonApiResource
{
    public function type(): string
    {
        return 'forum_posts';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ForumPost $post */
        $post = $this->resource;

        return [
            'ulid' => $post->ulid,
            'topic_id' => $post->topic_id,
            'parent_id' => $post->parent_id,
            // Публичная ссылка на родителя для вложенного рендера (ответы — один уровень).
            'parent_ulid' => $post->parent_id === null
                ? null
                : ForumPost::query()->whereKey($post->parent_id)->value('ulid'),
            'body' => $post->body,
            'creator_name' => $post->relationLoaded('creator') ? $post->creator?->name : null,
            'created_at' => $post->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'topic' => ForumTopicResource::class,
            'creator' => UserResource::class,
            'parent' => ForumPostResource::class,
        ];
    }
}
