<?php

/**
 * Настройки API v1 (TZ_DEVELOPER.md 7.1–7.2, ADR-0009).
 *
 * Пока файл покрывает только read-only эндпоинты поиска, отложенные из Фазы 4
 * (4.1): `/api/v1/posts/search` и `/api/v1/tags/autocomplete`. Лимиты, abilities
 * токенов Sanctum и остальные маршруты `/api/v1/*` — Фаза 7 разработчика.
 */
return [
    /*
     * Доступ к read-only эндпоинтам:
     * `true` — публично (правило ADR-0013 «гость только читает»);
     * `false` — только с токеном Sanctum (аутентификация API — 7.1).
     */
    'public_read' => (bool) env('API_PUBLIC_READ', true),

    // Поиск постов: размер страницы и его предел (cursor-пагинация, ADR-0009).
    'search' => [
        'per_page' => (int) env('API_SEARCH_PER_PAGE', 40),
        'max_per_page' => (int) env('API_SEARCH_MAX_PER_PAGE', 100),
    ],

    // Автодополнение тегов: сколько подсказок отдавать и их предел.
    'autocomplete' => [
        'limit' => (int) env('API_AUTOCOMPLETE_LIMIT', 20),
        'max_limit' => (int) env('API_AUTOCOMPLETE_MAX_LIMIT', 50),
        'min_query_length' => (int) env('API_AUTOCOMPLETE_MIN_QUERY_LENGTH', 1),
    ],
];
