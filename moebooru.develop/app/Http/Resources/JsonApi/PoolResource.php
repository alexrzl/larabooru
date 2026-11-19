<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Pool;
use Illuminate\Http\Request;

/**
 * Пул (TZ_DEVELOPER.md 10.3 `PoolDetailResource`: `ulid`, `name`, `description`,
 * `post_count`, `is_public`, `creator` (краткий `UserResource`), `created_at`).
 */
final class PoolResource extends JsonApiResource
{
    public function type(): string
    {
        return 'pools';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Pool $pool */
        $pool = $this->resource;

        return [
            'ulid' => $pool->ulid,
            'name' => $pool->name,
            'description' => $pool->description,
            'post_count' => $pool->post_count,
            'is_public' => (bool) $pool->is_public,
            'creator_name' => $pool->relationLoaded('creator') ? $pool->creator?->name : null,
            'created_at' => $pool->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'creator' => UserResource::class,
            'posts' => PostResource::class,
        ];
    }
}
