<?php

namespace App\Http\Resources\JsonApi;

use App\Models\ArtistUrl;
use Illuminate\Http\Request;

/**
 * Ссылка художника (TZ_DEVELOPER.md 7.2: `/api/v1/artists/{ulid}/urls`; AI-Фаза 5).
 */
final class ArtistUrlResource extends JsonApiResource
{
    public function type(): string
    {
        return 'artist_urls';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ArtistUrl $url */
        $url = $this->resource;

        return [
            'id' => $url->id,
            'artist_id' => $url->artist_id,
            'url' => $url->url,
            'normalized_url' => $url->normalized_url,
        ];
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return ['artist' => ArtistResource::class];
    }
}
