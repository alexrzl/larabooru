<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\TagAliasResource;
use App\Http\Resources\JsonApi\TagImplicationResource;
use App\Models\TagAlias;
use App\Models\TagImplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Алиасы и импликации тегов, API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Публично отдаются только **одобренные** записи (`is_pending = false`):
 * очередь предложений видна лишь в веб-интерфейсе модерации. Запись
 * (store/approve/reject) — следующий срез, через существующие Actions.
 */
final class TagAliasController extends Controller
{
    private const PER_PAGE = 50;

    private const MAX_PER_PAGE = 200;

    public function aliases(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $aliases = TagAlias::query()
            ->where('is_pending', false)
            ->with('alias')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $aliases->getCollection()->map(fn (TagAlias $alias): array => (new TagAliasResource($alias))->resolve())->all(),
            'meta' => [
                'current_page' => $aliases->currentPage(),
                'last_page' => $aliases->lastPage(),
                'per_page' => $aliases->perPage(),
                'total' => $aliases->total(),
            ],
        ]);
    }

    public function implications(Request $request): JsonResponse
    {
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $implications = TagImplication::query()
            ->where('is_pending', false)
            ->with(['predicate', 'consequent'])
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => $implications->getCollection()
                ->map(fn (TagImplication $implication): array => (new TagImplicationResource($implication))->resolve())
                ->all(),
            'meta' => [
                'current_page' => $implications->currentPage(),
                'last_page' => $implications->lastPage(),
                'per_page' => $implications->perPage(),
                'total' => $implications->total(),
            ],
        ]);
    }
}
