<?php

use Dotenv\Dotenv;

/**
 * Стражи `.env.example` (С40, Д6, С35 пост-ревью 2026-11-23).
 *
 * `.env.example` — не просто документация: его копируют в `.env` README, CI
 * (`cp .env.example .env`) и `composer setup`, поэтому он обязан парситься
 * phpdotenv и не содержать значений, которые молча ломают prod.
 */
function parsedEnvExample(): array
{
    return Dotenv::parse((string) file_get_contents(base_path('.env.example')));
}

test('.env.example is parseable by phpdotenv', function () {
    // До правки в файле была строка без `#`:
    //   MAIL_FILE_PATH=storage/app/mail, SENTRY_LARAVEL_DSN= (пусто)
    // phpdotenv бросал InvalidFileException, и `php artisan` завершался с
    // «The environment file is invalid!» — то есть свежая установка и CI падали.
    $parsed = parsedEnvExample();

    expect($parsed)->toBeArray()->not->toBeEmpty();
});

test('.env.example does not disable the secure session cookie silently', function () {
    $parsed = parsedEnvExample();

    // Д6: пустое значение перекрывало дефолт `app()->isProduction()`.
    expect($parsed['SESSION_SECURE_COOKIE'] ?? null)->toBe('false')
        ->and(config('session.secure'))->toBeFalse(); // тесты идут по http
});

test('.env.example ships working local defaults', function () {
    $parsed = parsedEnvExample();

    expect($parsed['FORTIFY_EMAIL_VERIFICATION'] ?? null)->toBe('false') // ADR-0013: local — без верификации
        ->and($parsed['APP_ENV'] ?? null)->toBe('local')
        // С35: пустые REVERB_APP_* уводили контейнер `reverb` в рестарт-цикл.
        ->and($parsed['REVERB_APP_ID'] ?? '')->not->toBe('')
        ->and($parsed['REVERB_APP_KEY'] ?? '')->not->toBe('')
        ->and($parsed['REVERB_APP_SECRET'] ?? '')->not->toBe('');
});

/**
 * Н23 пост-ревью 2026-11-23: переменная, которую читает наш конфиг, но которой
 * нет в `.env.example`, — невидима оператору (поведение меняется только кодом).
 * Проверяем только файлы проекта, дефолты фреймворка/вендоров сюда не входят.
 */
test('every env key of the project configs is documented in .env.example', function () {
    $files = [
        'analytics.php', 'api.php', 'appearance.php', 'media.php',
        'moderation.php', 'performance.php', 'search.php', 'security.php',
    ];

    $keys = [];
    foreach ($files as $file) {
        $contents = (string) file_get_contents(config_path($file));
        preg_match_all("/env\(\s*'([A-Z0-9_]+)'/", $contents, $matches);
        $keys = [...$keys, ...$matches[1]];
    }

    $documented = array_keys(parsedEnvExample());
    $missing = array_values(array_diff(array_unique($keys), $documented));

    expect($missing)->toBe([]);
});
