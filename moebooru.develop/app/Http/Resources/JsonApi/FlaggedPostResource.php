<?php

namespace App\Http\Resources\JsonApi;

use App\Models\FlaggedPostDetail;
use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;

/**
 * Жалоба на пост (TZ_DEVELOPER.md 10.3 `FlaggedPostResource`: `id`, `post`
 * (краткий `PostResource`), `reason`, `reporter` (имя), `created_at`, `is_resolved`).
 */
final class FlaggedPostResource extends JsonApiResource
{
    public function type(): string
    {
        return 'flagged_posts';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FlaggedPostDetail $flag */
        $flag = $this->resource;

        return [
            'id' => $flag->id,
            // Ссылка на пост для админ-страницы жалоб (в API — через relationship `post`).
            'post_ulid' => $flag->relationLoaded('post') ? $flag->post?->ulid : null,
            'post_preview' => $flag->relationLoaded('post') && $flag->post !== null
                ? MediaUrl::preview($flag->post)
                : null,
            'reason' => $flag->reason,
            'reporter' => $flag->relationLoaded('user') ? $flag->user?->name : null,
            'is_resolved' => (bool) $flag->is_resolved,
            'resolved_at' => $flag->resolved_at?->toIso8601String(),
            'created_at' => $flag->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'post' => PostResource::class,
            'reporter' => UserResource::class,
            'resolved_by' => UserResource::class,
        ];
    }
}
