<?php

namespace App\Http\Middleware;

use App\Models\IpBan;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Применяет IP-баны (С2 пост-ревью 2026-11-23).
 *
 * До этого middleware `ip_bans` только записывались: `BanIpAction` создавал строку,
 * админка её показывала, но ни один запрос её не проверял — бан был декоративным.
 *
 * Проверка идёт по `$request->ip()` (за nginx это реальный адрес клиента благодаря
 * `trustProxies` в `bootstrap/app.php`) и по `expires_at`: `null` — бессрочно,
 * прошедшая дата — бан истёк. Адрес нормализуется так же, как в `BanIpAction`.
 *
 * Подключён первым в группах `web` и `api`: забаненный IP отсекается до сессии,
 * CSRF и обращений к БД приложения. Гость и API-клиент получают 403.
 *
 * Два осознанных исключения:
 * - `/health` пропускается без проверки: публичный healthcheck обязан переживать
 *   падение БД, иначе мониторинг видит 500 вместо честного 503;
 * - при ошибке запроса к БД middleware пропускает запрос (fail-open) и пишет
 *   предупреждение в лог. Если БД недоступна, приложение всё равно не работает,
 *   а жёсткий отказ превратил бы диагностику в 500 без объяснения.
 */
final class EnsureIpIsNotBanned
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('health')) {
            return $next($request);
        }

        try {
            $ip = $request->ip();

            if ($ip !== null && IpBan::activeFor($ip)) {
                return $this->deny($request);
            }
        } catch (QueryException $e) {
            Log::warning('ip ban check failed, request allowed', [
                'ip' => $request->ip(),
                'error' => $e->getMessage(),
            ]);
        }

        return $next($request);
    }

    /**
     * Ответ забаненному адресу: JSON для API, страница ошибки для веба.
     */
    private function deny(Request $request): Response
    {
        $message = __('common.ip_banned_notice');

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        abort(403, $message);
    }
}
