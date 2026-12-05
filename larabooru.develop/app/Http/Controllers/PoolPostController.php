<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddPostToPoolRequest;
use App\Http\Requests\ReorderPoolPostsRequest;
use App\Models\Pool;
use App\Models\Post;
use App\Services\Counters\CountersService;
use App\Services\Pools\PoolMembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Состав пула (TZ_AI.md Фаза 7.8).
 *
 * `post_id` принимается и как внутренний id, и как ULID (пользователь видит
 * только ULID — в интерфейсе пула он и вводится).
 */
final class PoolPostController extends Controller
{
    #[Authorize('update', 'pool')]
    public function store(
        AddPostToPoolRequest $request,
        Pool $pool,
        CountersService $counters,
        PoolMembershipService $membership,
    ): RedirectResponse {
        $post = $this->resolvePost((string) $request->validated()['post_id']);

        // Чужой private/pending пост нельзя добавить в пул по ULID: иначе состав
        // пула раскрывает скрытый пост. Отвечаем той же ошибкой валидации, что и
        // на несуществующий ULID: разница 403/422 раскрывала бы существование
        // (ADR-0020).
        if ($post === null || Gate::denies('view', $post)) {
            throw ValidationException::withMessages([
                'post_id' => __('common.post_not_found'),
            ]);
        }

        // Волна 21: пост-родитель встаёт первым, остальные — в конец.
        $membership->add($pool, $post, $counters);

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('update', 'pool')]
    public function destroy(Pool $pool, Post $post, CountersService $counters): RedirectResponse
    {
        DB::transaction(function () use ($pool, $post, $counters): void {
            // Поста не было в пуле — состав не изменился, счётчик не трогаем.
            if (! $pool->posts()->whereKey($post->getKey())->exists()) {
                return;
            }

            $pool->posts()->detach($post->getKey());
            $counters->recomputePools([(int) $pool->getKey()]);
        });

        return back()->with('success', __('common.deleted'));
    }

    /**
     * Порядок постов в пуле: `sequence` пересчитывается по позиции в списке.
     * UI drag&drop — зона разработчика, эндпоинт готов для него.
     */
    #[Authorize('update', 'pool')]
    public function reorder(ReorderPoolPostsRequest $request, Pool $pool): RedirectResponse
    {
        /** @var list<int> $postIds */
        $postIds = $request->validated()['post_ids'];

        DB::transaction(function () use ($pool, $postIds): void {
            // Блокировка строки пула на время пересчёта порядка (ревью 2026-11-28).
            /** @var Pool $locked */
            $locked = Pool::query()->lockForUpdate()->findOrFail($pool->getKey());

            foreach ($postIds as $index => $postId) {
                $locked->posts()->updateExistingPivot($postId, ['sequence' => $index + 1]);
            }
        });

        return back()->with('success', __('common.saved'));
    }

    private function resolvePost(string $value): ?Post
    {
        if (ctype_digit($value)) {
            return Post::query()->find((int) $value);
        }

        return Post::query()->where('ulid', Str::upper($value))->first();
    }
}
