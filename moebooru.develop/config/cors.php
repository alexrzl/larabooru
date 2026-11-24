<?php

/**
 * CORS для API и служебных маршрутов (С13 пост-ревью 2026-11-23).
 *
 * Своего файла не было, поэтому действовал wildcard-конфиг фреймворка:
 * `allowed_origins => ['*']` на всех путях. Для API с токеном это лишнее —
 * браузерный клиент должен быть известен заранее.
 *
 * Значения — через env, чтобы staging/prod не правили код. `supports_credentials`
 * выключен: API аутентифицируется токеном Sanctum в заголовке, cookie не нужны.
 */
return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', (string) env('APP_URL', 'http://localhost'))),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => false,

];
