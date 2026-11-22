<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\PoolResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Pool;
use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pools API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Публичное чтение: список пулов и пул с постами (по `sequence`).
 * Создание/правка/добавление постов — веб-интерфейс, API-запись следующий срез.
 */
final class PoolController extends Controller
{
    private const PER_PAGE = 30;

    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $pools = Pool::query()
            ->with('creator')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $pools->getCollection()
                ->map(fn (Pool $pool): array => (new PoolResource($pool))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $pools->currentPage(),
                'last_page' => $pools->lastPage(),
                'per_page' => $pools->perPage(),
                'total' => $pools->total(),
            ],
        ]);
    }

    public function show(Pool $pool): JsonResponse
    {
        $posts = $pool->posts()
            ->orderByPivot('sequence')
            ->get();

        return response()->json([
            'data' => [
                'pool' => (new PoolResource($pool))->resolve(),
                'posts' => $posts->map(fn (Post $post): array => (new PostResource($post))->resolve())->all(),
            ],
        ]);
    }
}
