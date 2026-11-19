<?php

namespace App\Http\Resources\JsonApi;

use App\Models\PostTagHistory;
use Illuminate\Http\Request;

/**
 * История изменения тегов поста (TZ_DEVELOPER.md 10.3, props `Posts/Show`).
 *
 * `tags_before` / `tags_after` — нативные `text[]` (раздел 4.2), приходят
 * массивами; `user` — краткий автор изменения.
 */
final class PostTagHistoryResource extends JsonApiResource
{
    public function type(): string
    {
        return 'post_tag_histories';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PostTagHistory $history */
        $history = $this->resource;
        $user = $history->user;

        return [
            'tags_before' => $history->tags_before ?? [],
            'tags_after' => $history->tags_after ?? [],
            'user' => $user === null ? null : [
                'id' => $user->id,
                'name' => $user->name,
            ],
            'created_at' => $history->created_at?->toIso8601String(),
        ];
    }
}
