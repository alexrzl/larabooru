<?php

namespace App\Http\Middleware;

use App\Support\Postgres\StatementTimeout;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Предел времени для веб-поиска (С11 пост-ревью 2026-11-23, B24/§3.5 2026-11-28).
 *
 * Веб-лента с фильтром `?tags=` — поисковая точка входа, но живёт она в
 * `PostController::index()` и `HomeController`, которые `PostSearchService`
 * только наполняют: вернуть из сервиса Builder и снять лимит после выполнения
 * запроса нельзя. Поэтому лимит оборачивает сам HTTP-запрос к поисковой
 * странице и снимается в `finally` (`StatementTimeout::run`), а не остаётся
 * на сессии.
 *
 * Ставится только при непустом `tags` — ровно там, где раньше срабатывал
 * `PostSearchService::baseQuery()`. Обычный рендер страницы поста
 * (`relatedPosts()`, `neighbors()`) лимита не получает.
 */
final class SearchStatementTimeout
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // `tags` из строки запроса может быть массивом (`?tags[]=…`): это
        // невалидный вход, его отвергнет FormRequest; лимит в этом случае не нужен.
        $tags = $request->query('tags');

        if (! is_string($tags) || trim($tags) === '') {
            return $next($request);
        }

        return StatementTimeout::run(fn (): Response => $next($request));
    }
}
