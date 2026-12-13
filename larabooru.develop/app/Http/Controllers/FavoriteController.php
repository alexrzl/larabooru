<?php

namespace App\Http\Controllers;

use App\Http\Resources\JsonApi\PostResource;
use App\Models\Post;
use App\Support\Inertia\PaginationProps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Избранное пользователя (TZ_AI.md Фаза 7.3, props `Posts/Favorites`).
 *
 * Чтение — выборка по связи `favorites`, запись — тривиальный attach/detach
 * (TZ_AI.md 0.4 п.3). Права — `PostPolicy::favorite()`.
 */
final class FavoriteController extends Controller
{
    private const PER_PAGE = 40;

    public function index(Request $request): Response
    {
        $userId = (int) $request->user()?->getKey();

        $posts = Post::query()
            ->active()
            ->whereHas('favorites', fn (Builder $query) => $query->where('user_id', $userId))
            ->with('user')
            ->withCardRelations($request->user())
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('posts/Favorites', [
            'posts' => PaginationProps::wrap($posts, PostResource::class),
            'can' => ['create_post' => (bool) $request->user()?->can('create', Post::class)],
        ]);
    }

    #[Authorize('favorite', 'post')]
    public function store(Request $request, Post $post): RedirectResponse
    {
        // B7 ревью 2026-12-12: `createOrFirst` — двойной клик/параллельный
        // запрос не даёт 500 на unique(user_id, post_id), а возвращает запись.
        $post->favorites()->createOrFirst(['user_id' => $request->user()?->getKey()]);

        return back();
    }

    #[Authorize('favorite', 'post')]
    public function destroy(Request $request, Post $post): RedirectResponse
    {
        $post->favorites()->where('user_id', $request->user()?->getKey())->delete();

        return back();
    }
}
