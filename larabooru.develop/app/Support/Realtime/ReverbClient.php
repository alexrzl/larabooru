<?php

namespace App\Support\Realtime;

use Illuminate\Http\Request;

/**
 * Клиентская конфигурация Reverb (D9 ревью 2026-11-28).
 *
 * Раньше `key/wsHost/wsPort` запекались в JS-бандл через `VITE_REVERB_*` на
 * этапе `npm run build`. Стадия `assets` собирает образ из `.env.example`,
 * поэтому prod-бандл получал dev-ключ и `ws://localhost:8080`, а dev-сборка на
 * хосте — значения из лежащего рядом `.env.production`: один и тот же образ вёл
 * себя по-разному. Теперь конфиг отдаёт сервер (мета-тег `reverb-config`
 * в `app.blade.php`) — один образ годится для всех окружений.
 *
 * По умолчанию клиент подключается к тому же origin, через который открыта
 * страница: nginx проксирует `/app/` в Reverb (см. `docker/nginx/default.conf`),
 * поэтому домен и порт менять не нужно. Для отдельного WS-сервера (например,
 * `php artisan serve` без nginx) задаются `REVERB_PUBLIC_HOST/PORT/SCHEME`.
 */
final class ReverbClient
{
    /** Публичный ключ приложения Reverb; null — real-time не настроен. */
    public static function key(): ?string
    {
        $key = config('reverb.apps.apps.0.key');

        return is_string($key) && $key !== '' ? $key : null;
    }

    /** Явно заданный публичный хост WS (без схемы и порта). */
    public static function host(): ?string
    {
        $host = config('reverb.client.host');

        return is_string($host) && $host !== '' ? $host : null;
    }

    /** Явно заданный публичный порт WS. */
    public static function port(): ?int
    {
        $port = config('reverb.client.port');

        if (is_int($port)) {
            return $port;
        }

        return is_numeric($port) ? (int) $port : null;
    }

    /** Публичная схема WS: `http` (ws) или `https` (wss). */
    public static function scheme(): ?string
    {
        $scheme = config('reverb.client.scheme');

        if (! is_string($scheme)) {
            return null;
        }

        return match (strtolower($scheme)) {
            'http', 'ws' => 'http',
            'https', 'wss' => 'https',
            default => null,
        };
    }

    /**
     * Конфиг для мета-тега `reverb-config`: без ключа возвращается null, и клиент
     * не создаёт Echo (страницы работают без real-time).
     *
     * `host`/`port`/`scheme` = null означают «тот же origin, что у страницы».
     *
     * @return array{key: string, host: string|null, port: int|null, scheme: string|null}|null
     */
    public static function payload(): ?array
    {
        $key = self::key();

        if ($key === null) {
            return null;
        }

        return [
            'key' => $key,
            'host' => self::host(),
            'port' => self::port(),
            'scheme' => self::scheme(),
        ];
    }

    /**
     * Origin WebSocket для CSP `connect-src` (D10): `ws://host[:port]` или
     * `wss://host[:port]`. Без явной конфигурации берётся origin запроса.
     */
    public static function websocketOrigin(Request $request): string
    {
        $scheme = self::scheme() ?? ($request->isSecure() ? 'https' : 'http');
        $host = self::host() ?? $request->getHost();

        $port = self::port();

        if ($port === null) {
            $port = self::host() === null
                ? $request->getPort()
                : ($scheme === 'https' ? 443 : 80);
        }

        $defaultPort = $scheme === 'https' ? 443 : 80;
        $prefix = $scheme === 'https' ? 'wss' : 'ws';

        return $prefix.'://'.$host.($port === $defaultPort ? '' : ':'.$port);
    }

    /**
     * Источники для `connect-src`: WebSocket Reverb.
     *
     * @return list<string>
     */
    public static function connectSources(Request $request): array
    {
        if (self::key() === null) {
            return [];
        }

        return [self::websocketOrigin($request)];
    }
}
