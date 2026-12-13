<?php

/**
 * Границы производительности и диагностика (Dev-ФАЗА 10).
 */
return [
    /*
     * `Model::preventLazyLoading()` — ловит N+1 на страницах. По умолчанию
     * включено только в local; в CI можно включить `PREVENT_LAZY_LOADING=true`.
     */
    'prevent_lazy_loading' => (bool) env('PREVENT_LAZY_LOADING', env('APP_ENV') === 'local'),

    /*
     * `preventAccessingMissingAttributes()` — отдельный флаг (G1 ревью 2026-12-12):
     * раньше он был склеен с `preventLazyLoading`, поэтому N+1 в тестах не ловился
     * без риска упасть на `$user->locale` и подобных необъявленных атрибутах.
     */
    'prevent_accessing_missing_attributes' => (bool) env(
        'PREVENT_ACCESSING_MISSING_ATTRIBUTES',
        env('PREVENT_LAZY_LOADING', env('APP_ENV') === 'local'),
    ),

    /*
     * Порог «медленного запроса» в миллисекундах: `DB::listen()` пишет в лог
     * всё, что дольше (0 — выключить).
     */
    'slow_query_ms' => (int) env('SLOW_QUERY_MS', 200),
];
