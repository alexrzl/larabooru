<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Moderation\ResolveFlagAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\FlaggedPostResource;
use App\Models\FlaggedPostDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Модерация: жалобы на посты через API (TZ_DEVELOPER.md 7.2, AI-Фаза 7).
 *
 * Только стафф (`ability:admin`). Список — нерешённые жалобы; закрытие —
 * `ResolveFlagAction` (пишет `moderation_actions`, при `delete_post` снимает пост
 * из публикации и отправляет `PostStatusChanged`).
 */
final class AdminFlagController extends Controller
{
    private const PER_PAGE = 40;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(200, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $flags = FlaggedPostDetail::query()
            ->with(['post', 'user'])
            ->where('is_resolved', false)
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $flags->getCollection()
                ->map(fn (FlaggedPostDetail $flag): array => (new FlaggedPostResource($flag))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $flags->currentPage(),
                'last_page' => $flags->lastPage(),
                'per_page' => $flags->perPage(),
                'total' => $flags->total(),
            ],
        ]);
    }

    public function resolve(Request $request, FlaggedPostDetail $flag, ResolveFlagAction $action): JsonResponse
    {
        $data = $request->validate(['delete_post' => ['sometimes', 'boolean']]);

        $action->execute($request->user(), $flag, (bool) ($data['delete_post'] ?? false));

        return response()->json(['data' => ['id' => $flag->getKey(), 'is_resolved' => true]]);
    }
}
