<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Закрывает чтение API, когда `api.public_read = false` (С8 пост-ревью 2026-11-23).
 *
 * Раньше флаг действовал только на `posts/search` и `tags/autocomplete`, а остальные
 * read-маршруты оставались публичными — оператор считал API закрытым, хотя это не так.
 * Правило применяется ко всем `GET` в группе `api` и не задевает запись и логин.
 *
 * Требует, чтобы пользователь по токену уже был разрешён (`ResolveOptionalApiUser`
 * идёт раньше в группе `api`).
 */
final class EnsureApiReadAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET')) {
            return $next($request);
        }

        if (config('api.public_read', true)) {
            return $next($request);
        }

        abort_unless($request->user() !== null, 401, 'Authentication required for API reads.');

        return $next($request);
    }
}
