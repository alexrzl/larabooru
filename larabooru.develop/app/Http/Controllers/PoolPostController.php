<?php

namespace App\Http\Controllers;

use App\Http\Requests\AddPostToPoolRequest;
use App\Http\Requests\ReorderPoolPostsRequest;
use App\Models\Pool;
use App\Models\Post;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\Gate;

/**
 * Состав пула (TZ_AI.md Фаза 7.8).
 *
 * `post_id` принимается и как внутренний id, и как ULID (пользователь видит
 * только ULID — в интерфейсе пула он и вводится).
 */
final class PoolPostController extends Controller
{
    #[Authorize('update', 'pool')]
    public function store(AddPostToPoolRequest $request, Pool $pool): RedirectResponse
    {
        $post = $this->resolvePost((string) $request->validated()['post_id']);

        if ($post === null) {
            return back()->with('error', __('common.post_not_found'));
        }

        // Чужой private/pending пост нельзя добавить в пул по ULID: иначе
        // состав пула раскрывает скрытый пост, а `post_count` пула растёт.
        Gate::authorize('view', $post);

        $next = ((int) $pool->posts()->max('pool_post.sequence')) + 1;

        $pool->posts()->syncWithoutDetaching([$post->getKey() => ['sequence' => $next]]);
        $pool->increment('post_count');

        return back()->with('success', __('common.saved'));
    }

    #[Authorize('update', 'pool')]
    public function destroy(Pool $pool, Post $post): RedirectResponse
    {
        $pool->posts()->detach($post->getKey());
        $pool->decrement('post_count');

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

        foreach ($postIds as $index => $postId) {
            $pool->posts()->updateExistingPivot($postId, ['sequence' => $index + 1]);
        }

        return back()->with('success', __('common.saved'));
    }

    private function resolvePost(string $value): ?Post
    {
        if (ctype_digit($value)) {
            return Post::query()->find((int) $value);
        }

        return Post::query()->where('ulid', $value)->first();
    }
}
