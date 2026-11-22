<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\ArtistResource;
use App\Http\Resources\JsonApi\ArtistUrlResource;
use App\Models\Artist;
use App\Models\ArtistUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Artists API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Публичное чтение: список художников (с поиском по имени) и карточка со
 * ссылками (`artist_urls`, нормализованные `UrlNormalizerService`).
 */
final class ArtistController extends Controller
{
    private const PER_PAGE = 40;

    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));
        $search = trim((string) $request->query('q', ''));

        $artists = Artist::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'ilike', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $artists->getCollection()
                ->map(fn (Artist $artist): array => (new ArtistResource($artist))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $artists->currentPage(),
                'last_page' => $artists->lastPage(),
                'per_page' => $artists->perPage(),
                'total' => $artists->total(),
            ],
        ]);
    }

    public function show(Artist $artist): JsonResponse
    {
        $urls = $artist->urls()->orderBy('id')->get();

        return response()->json([
            'data' => [
                'artist' => (new ArtistResource($artist))->resolve(),
                'urls' => $urls->map(fn (ArtistUrl $url): array => (new ArtistUrlResource($url))->resolve())->all(),
            ],
        ]);
    }
}
