<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\PoolResource;
use App\Http\Resources\JsonApi\PostResource;
use App\Models\Pool;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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

        $user = $request->user();
        $isStaff = $user !== null && $user->hasAnyRole(['moderator', 'admin']);

        $pools = Pool::query()
            // Д3 пост-ревью: тот же фильтр, что в веб-версии — приватные пулы
            // видны владельцу и стаффу, остальным их в списке нет.
            ->when(! $isStaff, function (Builder $builder) use ($user): void {
                $builder->where(function (Builder $inner) use ($user): void {
                    $inner->where('is_public', true);

                    if ($user !== null) {
                        $inner->orWhere('user_id', $user->getKey());
                    }
                });
            })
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

    public function show(Request $request, Pool $pool): JsonResponse
    {
        Gate::authorize('view', $pool);

        // Состав пула не раскрывает посты, которых зритель не видит (Д3 пост-ревью):
        // иначе ULID приватного поста утекал вместе с пулом.
        $posts = $pool->posts()
            ->visibleTo($request->user())
            ->orderByPivot('sequence')
            ->get();

        return response()->json([
            'data' => [
                'pool' => (new PoolResource($pool))->resolve(),
                'posts' => $posts->map(fn (Post $post): array => (new PostResource($post))->resolve())->all(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Pool::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $pool = Pool::query()->create([
            'name' => (string) $data['name'],
            'description' => $data['description'] ?? null,
            'is_public' => (bool) ($data['is_public'] ?? true),
            'user_id' => $request->user()->getKey(),
            'post_count' => 0,
        ]);

        return response()->json(['data' => (new PoolResource($pool))->resolve()], 201);
    }

    public function update(Request $request, Pool $pool): JsonResponse
    {
        Gate::authorize('update', $pool);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_public' => ['sometimes', 'boolean'],
        ]);

        $pool->update($data);

        return response()->json(['data' => (new PoolResource($pool->refresh()))->resolve()]);
    }

    public function destroy(Pool $pool): JsonResponse
    {
        Gate::authorize('delete', $pool);

        $pool->delete();

        return response()->json(null, 204);
    }
}
