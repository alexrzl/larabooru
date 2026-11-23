<?php

namespace App\Http\Middleware;

use App\Services\Analytics\AnalyticsService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Просмотры страниц для аналитики (TZ_DEVELOPER.md, ФАЗА 8.1).
 *
 * Считаем только успешные Inertia-GET: админка, API, ассеты и POST-запросы
 * не учитываются. Если запрос — страница поста, дополнительно пишется
 * `posts.viewed` с ULID поста (метрика ТЗ 8.2).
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
            $post = $request->route()->parameter('post');
            $ulid = $post instanceof Model ? (string) $post->getAttribute('ulid') : null;

            $this->analytics->track('posts.viewed', ['post_ulid' => $ulid], $post instanceof Model ? $post : null);
        }

        return $response;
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
