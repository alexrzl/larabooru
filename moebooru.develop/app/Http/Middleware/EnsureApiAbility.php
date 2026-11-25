<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Проверка abilities токена Sanctum (TZ_DEVELOPER.md 7.1, ADR-0009).
 *
 * Использование: `->middleware('ability:posts.write')` или несколько через
 * запятую (`ability:posts.read,admin` — достаточно любой).
 *
 * Н6 пост-ревью 2026-11-23: почему `User::tokenCan()`, а не «как в документации»
 * `$request->user()->currentAccessToken()->can($ability)`. Sanctum так устроен:
 * `tokenCan()` возвращает `true`, когда у запроса нет токена доступа (сессионная
 * аутентификация), и проверяет abilities только для API-токенов. Замена на
 * `currentAccessToken()->can()` — не «фикс», а поломка: у сессионного запроса
 * `currentAccessToken()` = `null`, и вызов упал бы с 500. Обратная сторона этого
 * поведения: при включении `statefulApi()` сессионный пользователь прошёл бы
 * любую `ability:*` — это отдельный латентный риск (Н7, батч 6.4), а не дефект
 * данного middleware.
 */
final class EnsureApiAbility
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401, 'Unauthenticated.');
        }

        foreach ($abilities as $ability) {
            if ($user->tokenCan($ability)) {
                return $next($request);
            }
        }

        abort(403, 'Missing token ability: '.implode(', ', $abilities));
    }
}
