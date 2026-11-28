<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchPostsRequest;
use App\Models\AppSetting;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use App\Services\Search\PostSearchService;
use App\Services\Tags\RelatedTagsService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Стартовая страница: режим задаётся в админке (`home_mode`).
 *
 * - `latest`  — сразу список последних постов (делегируем `PostController::index`);
 * - `counter` — буру-счётчик со строкой поиска (как на классических бордах).
 */
final class HomeController extends Controller
{
    public const MODE_LATEST = 'latest';

    public const MODE_COUNTER = 'counter';

    public function index(
        SearchPostsRequest $request,
        PostSearchService $search,
        RelatedTagsService $related,
        PostController $posts,
    ): Response {
        if (AppSetting::get('home_mode', self::MODE_LATEST) !== self::MODE_COUNTER) {
            return $posts->index($request, $search, $related);
        }

        return Inertia::render('Home', [
            'counters' => [
                'posts' => Post::query()
                    ->where('status', Post::STATUS_ACTIVE)
                    ->guestSafe($request->user())
                    ->count(),
                'tags' => Tag::query()->where('is_disabled', false)->count(),
                'comments' => Comment::query()->where('is_spam', false)->count(),
                'users' => User::query()->count(),
                // Скрытые — всё, что не прошло модерацию: pending/flagged/deleted.
                // Объём скрытого контента — служебная информация, поэтому число
                // отдаём только стаффу (полная логика на странице — волна 2, V6).
                'hidden' => $request->user()?->can('moderation.view.queue') === true
                    ? Post::query()->where('status', '!=', Post::STATUS_ACTIVE)->count()
                    : null,
            ],
            'can' => [
                'upload' => $request->user()?->can('create', Post::class) ?? false,
            ],
        ]);
    }
}
