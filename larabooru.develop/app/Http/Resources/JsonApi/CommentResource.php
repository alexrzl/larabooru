<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Comment;
use App\Support\Posts\PostUrl;
use Illuminate\Http\Request;

/**
 * Комментарий (TZ_DEVELOPER.md 7.2: `/api/v1/comments`; AI-Фаза 5).
 *
 * `ip_addr` наружу не отдаётся (виден только модераторам — TZ 5.2).
 */
final class CommentResource extends JsonApiResource
{
    public function type(): string
    {
        return 'comments';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Comment $comment */
        $comment = $this->resource;

        $viewer = $request->user();
        $isStaff = $viewer !== null && ($viewer->hasRole('moderator') || $viewer->hasRole('admin'));

        return [
            'ulid' => $comment->ulid,
            'post_id' => $comment->post_id,
            // Гибридный адрес (D-1): у публичного активного поста ссылка — по
            // числовому id, у остальных — по ULID. `post_url` — единственный
            // источник ссылки для страниц модерации.
            'post_ulid' => $comment->relationLoaded('post') ? $comment->post?->ulid : null,
            'post_url' => $comment->relationLoaded('post') && $comment->post !== null
                ? PostUrl::path($comment->post)
                : null,
            'body' => $comment->body,
            // Ответ на комментарий (один уровень вложенности): ULID родителя.
            'parent_ulid' => $comment->relationLoaded('parent') ? $comment->parent?->ulid : null,
            'is_spam' => (bool) $comment->is_spam,
            // Краткая подпись автора для Inertia-страницы (props `Posts/Show`).
            // В API это дублирует relationship `user` (`?include=user`) — как `post_id`
            // дублирует `post`; форма зафиксирована в docs/props-contract.md.
            'author' => [
                'id' => $comment->user?->id,
                'name' => $comment->user?->name,
            ],
            'ip_addr' => $this->when($isStaff, $comment->ip_addr),
            'edited_at' => $comment->edited_at?->toIso8601String(),
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'post' => PostResource::class,
            'user' => UserResource::class,
        ];
    }
}
