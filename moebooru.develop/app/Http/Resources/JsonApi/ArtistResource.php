<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Artist;
use Illuminate\Http\Request;

/**
 * Художник (TZ_DEVELOPER.md 7.2: `/api/v1/artists`; AI-Фаза 5).
 */
final class ArtistResource extends JsonApiResource
{
    public function type(): string
    {
        return 'artists';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Artist $artist */
        $artist = $this->resource;

        return [
            'ulid' => $artist->ulid,
            'name' => $artist->name,
            'alias_name' => $artist->relationLoaded('alias') ? $artist->alias?->name : null,
            'group_name' => $artist->relationLoaded('group') ? $artist->group?->name : null,
            'created_at' => $artist->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return [
            'alias' => ArtistResource::class,
            'group' => ArtistResource::class,
            'updater' => UserResource::class,
            'urls' => ArtistUrlResource::class,
        ];
    }
}
