<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\TagResource;
use App\Models\Tag;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tags API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Публичное чтение (ADR-0013): список с поиском и фильтром категории,
 * карточка по slug. Автодополнение — отдельный эндпоинт `/tags/autocomplete`.
 */
final class TagController extends Controller
{
    private const PER_PAGE = 40;

    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $tags = Tag::query()
            ->when($request->query('q') !== null, fn ($query) => $query->search((string) $request->query('q')))
            ->when($request->query('category') !== null, fn ($query) => $query->byCategory((string) $request->query('category')))
            ->orderByDesc('post_count')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $tags->getCollection()->map(fn (Tag $tag): array => (new TagResource($tag))->resolve())->all(),
            'meta' => [
                'current_page' => $tags->currentPage(),
                'last_page' => $tags->lastPage(),
                'per_page' => $tags->perPage(),
                'total' => $tags->total(),
            ],
        ]);
    }

    public function show(Tag $tag): JsonResponse
    {
        return response()->json(['data' => (new TagResource($tag))->resolve()]);
    }
}
