<?php

namespace App\Http\Middleware;

use App\Models\Ban;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Блокирует доступ пользователям с активным баном (TZ_DEVELOPER.md 2.1, 6.5).
 *
 * Активный бан — запись в `bans` с `expires_at = null` (бессрочный) или в будущем.
 * Гость проходит дальше: его ограничивают auth-маршруты.
 * Заблокированный пользователь разлогинивается и получает сообщение на странице входа;
 * в API (в т.ч. с токеном Sanctum) — 403 JSON, потому что сессии там нет.
 */
class EnsureUserIsNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if (! Ban::activeForUser((int) $user->getKey())) {
            return $next($request);
        }

        // Д4 пост-ревью: middleware подключён и к группе `api` — без этой ветки
        // забаненный получал бы редирект на web-логин вместо отказа.
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => __('common.account_banned')], 403);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('status', __('common.account_banned'));
    }
}
