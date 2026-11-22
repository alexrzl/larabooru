<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Проверка abilities токена Sanctum (TZ_DEVELOPER.md 7.1, ADR-0009).
 *
 * Использование: `->middleware('ability:posts.write')` или несколько через
 * запятую (`ability:posts.read,admin` — достаточно любой). `User::tokenCan()`
 * сам учитывает случай сессионной аутентификации (нет токена — доступ полный,
 * abilities ограничивают только API-токены).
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
