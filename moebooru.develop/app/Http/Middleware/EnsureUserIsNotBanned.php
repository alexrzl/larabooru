<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Блокирует доступ пользователям с активным баном (TZ_DEVELOPER.md 2.1, 6.5).
 *
 * Активный бан — запись в `bans` с `expires_at = null` (бессрочный) или в будущем.
 * Гость проходит дальше: его ограничивают auth-маршруты.
 * Заблокированный пользователь разлогинивается и получает сообщение на странице входа.
 */
class EnsureUserIsNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $isBanned = DB::table('bans')
            ->where('user_id', $user->getKey())
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();

        if (! $isBanned) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('status', __('common.account_banned'));
    }
}
