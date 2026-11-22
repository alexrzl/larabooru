<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Pool;
use App\Models\Post;
use App\Services\Counters\CountersService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
    public function store(Request $request, Pool $pool, CountersService $counters): JsonResponse
    {
        Gate::authorize('update', $pool);

        $data = $request->validate(['post_id' => ['required']]);

        $post = $this->resolvePost($data['post_id']);

        if ($post === null) {
            throw ValidationException::withMessages(['post_id' => __('common.post_not_found')]);
        }

        $exists = $pool->posts()->whereKey($post->getKey())->exists();

        if (! $exists) {
            $next = ((int) $pool->posts()->max('pool_post.sequence')) + 1;
            $pool->posts()->syncWithoutDetaching([$post->getKey() => ['sequence' => $next]]);
        }

        $counters->recomputePools([(int) $pool->getKey()]);

        return response()->json([
            'data' => ['post_id' => $post->getKey(), 'added' => ! $exists],
        ], $exists ? 200 : 201);
    }

    public function destroy(Pool $pool, Post $post, CountersService $counters): JsonResponse
    {
        Gate::authorize('update', $pool);

        $pool->posts()->detach($post->getKey());
        $counters->recomputePools([(int) $pool->getKey()]);

        return response()->json(null, 204);
    }

    private function resolvePost(mixed $value): ?Post
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return Post::query()->find((int) $value);
        }

        return is_string($value) ? Post::query()->where('ulid', $value)->first() : null;
    }
}
