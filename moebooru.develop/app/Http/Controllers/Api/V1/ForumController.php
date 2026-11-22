<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\ForumPostResource;
use App\Http\Resources\JsonApi\ForumTopicResource;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Forum API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Публичное чтение: список тем (закреплённые сверху) и тема с ответами.
 * Создание тем/ответов и модерация — веб-интерфейс; API-запись — следующий срез.
 */
final class ForumController extends Controller
{
    private const PER_PAGE = 30;

    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $topics = ForumTopic::query()
            ->with('creator')
            ->orderByDesc('is_sticky')
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $topics->getCollection()
                ->map(fn (ForumTopic $topic): array => (new ForumTopicResource($topic))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $topics->currentPage(),
                'last_page' => $topics->lastPage(),
                'per_page' => $topics->perPage(),
                'total' => $topics->total(),
            ],
        ]);
    }

    public function show(ForumTopic $topic): JsonResponse
    {
        $posts = $topic->posts()
            ->with('creator')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'topic' => (new ForumTopicResource($topic))->resolve(),
                'posts' => $posts->map(fn (ForumPost $post): array => (new ForumPostResource($post))->resolve())->all(),
            ],
        ]);
    }
}
