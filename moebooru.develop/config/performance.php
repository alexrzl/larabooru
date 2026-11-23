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
     * Порог «медленного запроса» в миллисекундах: `DB::listen()` пишет в лог
     * всё, что дольше (0 — выключить).
     */
    'slow_query_ms' => (int) env('SLOW_QUERY_MS', 200),
];
