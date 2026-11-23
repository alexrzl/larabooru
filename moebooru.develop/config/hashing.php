<?php

/**
 * Хеширование паролей (TZ_DEVELOPER.md 9.5): по умолчанию Argon2id.
 *
 * Если сборка PHP без Argon2 (`PASSWORD_ARGON2ID` не определён), в `.env`
 * достаточно поставить `HASH_DRIVER=bcrypt` — код менять не нужно.
 */
return [
    'driver' => env('HASH_DRIVER', 'argon2id'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => true,
        'limit' => null,
    ],

    'argon' => [
        'memory' => (int) env('ARGON_MEMORY', 65536),
        'threads' => (int) env('ARGON_THREADS', 1),
        'time' => (int) env('ARGON_TIME', 4),
        'verify' => true,
    ],

    // Перехешировать пароль при входе, если параметры драйвера изменились.
    'rehash_on_login' => true,
];
