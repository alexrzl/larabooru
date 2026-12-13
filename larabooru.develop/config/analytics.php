<?php

/**
 * Аналитика (TZ_DEVELOPER.md, ФАЗА 8; dev-phase-08.md).
 */
return [
    /*
     * Сбор событий. `false` полностью выключает запись (`track()` — no-op),
     * полезно на staging, чтобы не засорять агрегаты.
     */
    'enabled' => (bool) env('ANALYTICS_ENABLED', true),

    /*
     * Сколько дней хранить сырые события в `analytics_events`
     * (агрегаты в `analytics_daily_aggregates` — бессрочно, ТЗ 8.2).
     */
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),

    // Во сколько агрегировать прошедший день (ТЗ: 03:00).
    'aggregate_at' => (string) env('ANALYTICS_AGGREGATE_AT', '03:00'),

    // Во сколько удалять устаревшие события.
    'prune_at' => (string) env('ANALYTICS_PRUNE_AT', '04:30'),

    /*
     * G3 ревью 2026-12-12: события сначала копятся в Redis-списке, а раз в минуту
     * `FlushAnalyticsBufferJob` пишет их пачкой. Иначе на каждый просмотр —
     * отдельная джоба и отдельный INSERT.
     */
    'buffer' => [
        'enabled' => (bool) env('ANALYTICS_BUFFER_ENABLED', true),
        'key' => (string) env('ANALYTICS_BUFFER_KEY', 'analytics:buffer'),
        'chunk' => (int) env('ANALYTICS_BUFFER_CHUNK', 500),
    ],

    /*
     * Внешняя аналитика (Plausible/Umami) — скрипт подключается только в prod
     * и только если `enabled` (ТЗ 8.4).
     */
    'external' => [
        'enabled' => (bool) env('ANALYTICS_EXTERNAL_ENABLED', false),
        'provider' => (string) env('ANALYTICS_EXTERNAL_PROVIDER', 'plausible'),
        'url' => (string) env('ANALYTICS_EXTERNAL_URL', ''),
        'domain' => (string) env('ANALYTICS_EXTERNAL_DOMAIN', ''),
        // С15 пост-ревью 2026-11-23: внешний скрипт подключается из Inertia-prop,
        // то есть его адрес приходит из конфига оператора. SRI (если задан) и
        // allowlist хостов не дают подменить скрипт при компрометации конфига.
        'integrity' => (string) env('ANALYTICS_EXTERNAL_INTEGRITY', ''),
        'allowed_hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ANALYTICS_EXTERNAL_ALLOWED_HOSTS', '')),
        ))),
    ],

    // Сколько точек отдавать дашборду по умолчанию (период «месяц»).
    'dashboard' => [
        'default_days' => (int) env('ANALYTICS_DASHBOARD_DAYS', 30),
        'max_days' => (int) env('ANALYTICS_DASHBOARD_MAX_DAYS', 365),
        'top_tags' => 20,
        'top_posts' => 10,
    ],
];
