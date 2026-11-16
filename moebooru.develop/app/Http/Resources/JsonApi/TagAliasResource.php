<?php

namespace App\Http\Resources\JsonApi;

use App\Models\TagAlias;
use Illuminate\Http\Request;

/**
 * Алиас тега (TZ_DEVELOPER.md 7.2: `/api/v1/tag_aliases`; AI-Фаза 5).
 */
final class TagAliasResource extends JsonApiResource
{
    public function type(): string
    {
        return 'tag_aliases';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TagAlias $alias */
        $alias = $this->resource;

        return [
            'id' => $alias->id,
            'name' => $alias->name,
            'alias_id' => $alias->alias_id,
            'alias_name' => $alias->relationLoaded('alias') ? $alias->alias?->name : null,
            'is_pending' => (bool) $alias->is_pending,
            'reason' => $alias->reason,
            'created_at' => $alias->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'alias' => TagResource::class,
            'creator' => UserResource::class,
        ];
    }
}
