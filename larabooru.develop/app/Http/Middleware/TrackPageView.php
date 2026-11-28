<?php

namespace App\Http\Middleware;

use App\Models\Post;
use App\Services\Analytics\AnalyticsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Просмотры страниц для аналитики (TZ_DEVELOPER.md, ФАЗА 8.1).
 *
 * Считаем только успешные Inertia-GET: админка, API, ассеты и POST-запросы
 * не учитываются. Если запрос — страница поста, дополнительно пишется
 * `posts.viewed` с subject_id/ULID поста (метрика ТЗ 8.2).
 */
final class TrackPageView
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldTrack($request, $response)) {
            return $response;
        }

        $route = $request->route()->getName() ?? '';
        $this->analytics->track('page.viewed', ['route' => $route, 'path' => $request->path()]);

        if ($route === 'posts.show') {
            $post = $this->resolvePost($request);

            $this->analytics->track('posts.viewed', ['post_ulid' => $post?->ulid], $post);
        }

        return $response;
    }

    /**
     * Пост из параметра маршрута.
     *
     * `posts/{post}` объявлен без implicit binding: параметр приходит строкой
     * (числовой id или ULID), поэтому модель нужно резолвить явно — иначе
     * `posts.viewed` писался без subject (баг аналитики, ревью 2026-11-28).
     */
    private function resolvePost(Request $request): ?Post
    {
        $parameter = $request->route()?->parameter('post');

        // Если когда-нибудь включат implicit binding — не делаем лишний запрос.
        if ($parameter instanceof Post) {
            return $parameter;
        }

        if (! is_string($parameter) || $parameter === '') {
            return null;
        }

        return ctype_digit($parameter)
            ? Post::query()->find((int) $parameter)
            : Post::query()->where('ulid', $parameter)->first();
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || ! $response->isSuccessful()) {
            return false;
        }

        if (! $request->inertia()) {
            return false;
        }

        $path = $request->path();

        return ! str_starts_with($path, 'admin')
            && ! str_starts_with($path, 'api/')
            && ! str_starts_with($path, 'dev/');
    }
}
