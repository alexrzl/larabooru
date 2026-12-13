<?php

/**
 * Заголовки безопасности (TZ_DEVELOPER.md 9.3, dev-phase-09.md).
 *
 * CSP собирается из этих списков; в local автоматически добавляются источники
 * Vite (5173) и Reverb (8080), иначе dev-сервер не смог бы подключить HMR.
 */
return [
    'csp' => [
        'report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', false),

        // Базовые директивы (prod).
        'directives' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'"],
            // Tailwind/компоненты используют inline-стили (style="width: …%").
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:'],
            'media-src' => ["'self'", 'blob:'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'object-src' => ["'none'"],
        ],

        // Дополнительные источники только в local (Vite HMR + Reverb WS).
        'local' => [
            'script-src' => ['http://localhost:5173', "'unsafe-inline'"],
            'style-src' => ['http://localhost:5173'],
            // V20 ревью 2026-11-28: шрифты Vite-плагина идут с :5173 и без
            // этой директивы браузер откатывался на системный шрифт.
            'font-src' => ['http://localhost:5173'],
            'connect-src' => ['ws://localhost:5173', 'ws://localhost:8080', 'http://localhost:5173'],
        ],
    ],

    /*
     * Лимиты парольных маршрутов Fortify (TZ_DEVELOPER.md 9.2). Вынесены в конфиг,
     * чтобы локальные E2E-прогоны могли поднять их (Dev-Фаза 11), не меняя
     * боевые 3/час: дефолты совпадают с прежними жёсткими значениями.
     */
    'rate_limits' => [
        'login_per_minute' => (int) env('SECURITY_LOGIN_PER_MINUTE', 5),
        'register_per_hour' => (int) env('SECURITY_REGISTER_PER_HOUR', 3),
        'password_email_per_hour' => (int) env('SECURITY_PASSWORD_EMAIL_PER_HOUR', 3),
    ],

    'headers' => [
        'X-Frame-Options' => 'SAMEORIGIN',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
    ],

    /*
     * HSTS — только по HTTPS и только в prod (в local не нужен и мешает).
     */
    'hsts' => [
        'enabled' => (bool) env('SECURITY_HSTS_ENABLED', true),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => (bool) env('SECURITY_HSTS_SUBDOMAINS', true),
    ],

    /*
     * SSRF-защита для «загрузки по URL» (`App\Support\Http\UrlGuard`).
     * Пока такой фичи нет — сервис и правила готовы заранее.
     */
    'ssrf' => [
        'allowed_schemes' => ['http', 'https'],
        'max_bytes' => (int) env('SECURITY_SSRF_MAX_BYTES', 10_485_760),
        'timeout' => (int) env('SECURITY_SSRF_TIMEOUT', 10),
        'allowed_content_types' => [
            'image/*',
            'video/*',
            'application/octet-stream',
        ],
    ],
];
