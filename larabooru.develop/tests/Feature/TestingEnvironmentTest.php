<?php

/**
 * Страж тестового окружения (Д9 пост-ревью 2026-11-23).
 *
 * `docker-compose.yml` задаёт контейнеру `app` переменные (`APP_ENV=local`,
 * `QUEUE/CACHE/SESSION=redis`, `DB_DATABASE=moobooru_develop`), а PHPUnit без
 * `force="true"` их не перебивает: тесты уходили в окружение `local`, работали
 * по dev-базе, и `RefreshDatabase` её очищал. Значения форсируются и в `$_SERVER`
 * (блок `<server>` в `phpunit.xml`) — его Laravel читает первым.
 *
 * Тесты падают, если из `phpunit.xml` убрать `force="true"` или подменить тестовую БД.
 */
test('tests run in the testing environment on the test database', function () {
    $database = (string) config('database.connections.pgsql.database');

    expect(app()->environment())->toBe('testing')
        ->and(config('database.default'))->toBe('pgsql')
        ->and($database)->toBe('larabooru_develop_test')
        ->and($database)->not->toBe('moobooru_develop');
});

test('the forced values reach $_SERVER, which Laravel reads first', function () {
    // phpdotenv читает $_SERVER раньше $_ENV, поэтому одного `<env force>` мало:
    // окружение контейнера задаёт APP_ENV/QUEUE/CACHE/SESSION и попадает в $_SERVER.
    expect($_SERVER['APP_ENV'] ?? null)->toBe('testing')
        ->and($_SERVER['DB_DATABASE'] ?? null)->toBe('larabooru_develop_test')
        ->and($_SERVER['QUEUE_CONNECTION'] ?? null)->toBe('sync');
});

test('drivers, mail and performance flags are forced for tests', function () {
    expect(config('queue.default'))->toBe('sync')
        ->and(config('cache.default'))->toBe('array')
        ->and(config('session.driver'))->toBe('array')
        ->and(config('mail.default'))->toBe('array')
        // G1 ревью 2026-12-12: N+1-гард включён на весь прогон, а доступ к
        // непрочитанным атрибутам — отдельный флаг и остаётся выключенным.
        ->and(config('performance.prevent_lazy_loading'))->toBeTrue()
        ->and(config('performance.prevent_accessing_missing_attributes'))->toBeFalse();
});
