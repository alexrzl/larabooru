<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Разрешает пользователя по токену Sanctum, если он передан, но не требует его
 * (TZ_DEVELOPER.md 7.1, ADR-0009).
 *
 * Публичное чтение API остаётся публичным, но владелец и стафф получают свои права:
 * без этого `$request->user()` на read-маршрутах всегда `null` (guard по умолчанию —
 * `web`, сессии у API-клиента нет), из-за чего политики (`Gate::authorize('view', …)`)
 * и зависящие от роли поля (`ip_addr` в `CommentResource`) работали неверно
 * (Д3/С10 пост-ревью 2026-11-23).
 *
 * Порядок в группе `api` важен: этот middleware идёт перед `EnsureApiReadAccess`.
 */
final class ResolveOptionalApiUser
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            $user = Auth::guard('sanctum')->user();

            if ($user !== null) {
                // Тот же приём, что у `auth:sanctum`: дальше guard по умолчанию —
                // `sanctum`, поэтому `$request->user()` и `Gate` видят токен-пользователя.
                Auth::shouldUse('sanctum');
            }
        }

        return $next($request);
    }
}
