<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RemovePostFromPoolRequest;
use App\Models\Pool;
use App\Models\Post;
use App\Services\Counters\CountersService;
use App\Services\Pools\PoolMembershipService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pools API v1: состав пула (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Повторяет контракт веб-маршрутов: `POST /pools/{pool}/posts` принимает
 * `post_id` (внутренний id **или** ULID), `DELETE /pools/{pool}/posts/{post}`.
 * Счётчик `post_count` пересчитывается `CountersService::recomputePools()`
 * (так устроен `PoolObserver`; ручной инкремент давал расхождения).
 */
final class PoolPostController extends Controller
{
    public function store(
        Request $request,
        Pool $pool,
        CountersService $counters,
        PoolMembershipService $membership,
    ): JsonResponse {
        Gate::authorize('update', $pool);

        $data = $request->validate(['post_id' => ['required']]);

        $post = $this->resolvePost($data['post_id']);

        // Как в веб-контроллере: чужой private/pending пост по ULID не
        // добавляем, иначе состав пула раскрывает скрытый пост (ADR-0020).
        if ($post === null || Gate::denies('view', $post)) {
            throw ValidationException::withMessages([
                'post_id' => __('common.post_not_found'),
            ]);
        }

        // Волна 21: родитель встаёт первым, остальные — в конец.
        $added = $membership->add($pool, $post, $counters);

        return response()->json([
            'data' => ['post_id' => $post->getKey(), 'added' => $added],
        ], $added ? 201 : 200);
    }

    public function destroy(
        RemovePostFromPoolRequest $request,
        Pool $pool,
        Post $post,
        PoolMembershipService $membership,
        CountersService $counters,
    ): JsonResponse {
        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        // Волна 25: те же опции, что в вебе (с дочерними / новый родитель).
        $options = $request->options();

        $membership->remove(
            $pool,
            $post,
            $user,
            $options['with_children'],
            $options['new_parent_ulid'],
            $counters,
        );

        return response()->json(null, 204);
    }

    private function resolvePost(mixed $value): ?Post
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return Post::query()->find((int) $value);
        }

        return is_string($value) && $value !== ''
            ? Post::query()->where('ulid', Str::upper($value))->first()
            : null;
    }
}
