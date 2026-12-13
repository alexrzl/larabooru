<?php

/**
 * План волны 37 §1.4: Sentry выключен без DSN и не отправляет PII по умолчанию.
 *
 * Живая отправка события проверяется `php artisan sentry:test` на стенде
 * (нужен DSN), здесь — безопасные дефолты, чтобы тесты/локальная разработка
 * не начали слать данные наружу.
 */
test('sentry stays disabled without a dsn and never sends pii by default', function () {
    // Пустая строка (`.env` без DSN) и `null` одинаково выключают SDK.
    expect(config('sentry.dsn'))->toBeEmpty()
        ->and((bool) config('sentry.send_default_pii'))->toBeFalse();
});
