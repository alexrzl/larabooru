<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Reverb Server
    |--------------------------------------------------------------------------
    |
    | This option controls the default server used by Reverb to handle
    | incoming messages as well as broadcasting message to all your
    | connected clients. At this time only "reverb" is supported.
    |
    */

    'default' => env('REVERB_SERVER', 'reverb'),

    /*
    |--------------------------------------------------------------------------
    | Client (browser) connection
    |--------------------------------------------------------------------------
    |
    | Публичные параметры WebSocket для клиента (D9 ревью 2026-11-28). Значения
    | уходят в `<meta name="reverb-config">` при рендере страницы, а не в JS-бандл: один
    | собранный образ работает в dev и prod без пересборки.
    |
    | Пустые значения — «подключаться к тому же origin, что и страница» (nginx
    | проксирует `/app/` в Reverb). Отдельный WS-сервер (без nginx) задаётся
    | через REVERB_PUBLIC_HOST / REVERB_PUBLIC_PORT / REVERB_PUBLIC_SCHEME.
    |
    */

    'client' => [
        'host' => env('REVERB_PUBLIC_HOST'),
        'port' => env('REVERB_PUBLIC_PORT'),
        'scheme' => env('REVERB_PUBLIC_SCHEME'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reverb Servers
    |--------------------------------------------------------------------------
    |
    | Here you may define details for each of the supported Reverb servers.
    | Each server has its own configuration options that are defined in
    | the array below. You should ensure all the options are present.
    |
    */

    'servers' => [

        'reverb' => [
            'host' => env('REVERB_SERVER_HOST', '0.0.0.0'),
            'port' => env('REVERB_SERVER_PORT', 8080),
            'path' => env('REVERB_SERVER_PATH', ''),
            'hostname' => env('REVERB_HOST'),
            'options' => [
                'tls' => [],
            ],
            'max_request_size' => env('REVERB_MAX_REQUEST_SIZE', 10_000),
            'scaling' => [
                'enabled' => env('REVERB_SCALING_ENABLED', false),
                'channel' => env('REVERB_SCALING_CHANNEL', 'reverb'),
                'server' => [
                    'url' => env('REDIS_URL'),
                    'host' => env('REDIS_HOST', '127.0.0.1'),
                    'port' => env('REDIS_PORT', '6379'),
                    'username' => env('REDIS_USERNAME'),
                    'password' => env('REDIS_PASSWORD'),
                    'database' => env('REDIS_DB', '0'),
                    'timeout' => env('REDIS_TIMEOUT', 60),
                ],
            ],
            'pulse_ingest_interval' => env('REVERB_PULSE_INGEST_INTERVAL', 15),
            'telescope_ingest_interval' => env('REVERB_TELESCOPE_INGEST_INTERVAL', 15),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Reverb Applications
    |--------------------------------------------------------------------------
    |
    | Here you may define how Reverb applications are managed. If you choose
    | to use the "config" provider, you may define an array of apps which
    | your server will support, including their connection credentials.
    |
    */

    'apps' => [

        'provider' => 'config',

        'apps' => [
            [
                'key' => env('REVERB_APP_KEY'),
                'secret' => env('REVERB_APP_SECRET'),
                'app_id' => env('REVERB_APP_ID'),
                'options' => [
                    'host' => env('REVERB_HOST'),
                    'port' => env('REVERB_PORT', 443),
                    'scheme' => env('REVERB_SCHEME', 'https'),
                    'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
                ],
                // С12 пост-ревью 2026-11-23: `['*']` пропускал WebSocket с любого
                // Origin. ВАЖНО (Dev-Фаза 11): Reverb сравнивает `parse_url($origin, PHP_URL_HOST)`
                // с этими значениями через `Str::is()`, то есть здесь должны быть
                // ХОСТЫ (`example.com`, `*.example.com`), а не полные URL. Полный
                // `APP_URL` (`http://localhost:8000`) не совпадал ни с одним origin
                // и Reverb отклонял ЛЮБОЕ подключение (ошибка pusher 4009).
                'allowed_origins' => (static function (): array {
                    $configured = array_values(array_filter(array_map(
                        'trim',
                        explode(',', (string) env('REVERB_ALLOWED_ORIGINS', '')),
                    )));

                    if ($configured !== []) {
                        return $configured;
                    }

                    $host = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST);

                    return is_string($host) && $host !== '' ? [$host] : ['localhost'];
                })(),
                // Числа приводим к int: `env()` из `.env` отдаёт строку, и
                // `max_connections` уезжал в конфиг как `'1000'` (CI: тест ждал int).
                'ping_interval' => (int) env('REVERB_APP_PING_INTERVAL', 60),
                'activity_timeout' => (int) env('REVERB_APP_ACTIVITY_TIMEOUT', 30),
                'max_connections' => (int) env('REVERB_APP_MAX_CONNECTIONS', 1000),
                'max_message_size' => (int) env('REVERB_APP_MAX_MESSAGE_SIZE', 10_000),
                'accept_client_events_from' => env('REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM', 'members'),
                'rate_limiting' => [
                    'enabled' => (bool) env('REVERB_APP_RATE_LIMITING_ENABLED', true),
                    'max_attempts' => (int) env('REVERB_APP_RATE_LIMIT_MAX_ATTEMPTS', 60),
                    'decay_seconds' => (int) env('REVERB_APP_RATE_LIMIT_DECAY_SECONDS', 60),
                    'terminate_on_limit' => (bool) env('REVERB_APP_RATE_LIMIT_TERMINATE', false),
                ],
            ],
        ],

    ],

];
