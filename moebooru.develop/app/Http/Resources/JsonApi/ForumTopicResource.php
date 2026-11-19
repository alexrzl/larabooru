<?php

namespace App\Http\Resources\JsonApi;

use App\Models\ForumTopic;
use Illuminate\Http\Request;

/**
 * Тема форума (TZ_DEVELOPER.md 7.2: `/api/v1/forum_topics`; AI-Фаза 5).
 */
final class ForumTopicResource extends JsonApiResource
{
    public function type(): string
    {
        return 'forum_topics';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ForumTopic $topic */
        $topic = $this->resource;

        return [
            'ulid' => $topic->ulid,
            'title' => $topic->title,
            'is_sticky' => (bool) $topic->is_sticky,
            'is_locked' => (bool) $topic->is_locked,
            'response_count' => $topic->response_count,
            // Краткая подпись автора для Inertia (как `alias_name` у тегов);
            // в API полные данные — через relationship `creator`.
            'creator_name' => $topic->relationLoaded('creator') ? $topic->creator?->name : null,
            'created_at' => $topic->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'creator' => UserResource::class,
            'posts' => ForumPostResource::class,
        ];
    }
}
