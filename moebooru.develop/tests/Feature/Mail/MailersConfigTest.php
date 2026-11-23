<?php

/**
 * Почта в local: конфигурация майлеров (ADR-0024).
 *
 * `file` — ловушка-каталог (без Docker), `mailpit` — SMTP-ловушка из
 * docker-compose с веб-UI, `smtp` — реальная отправка для staging/prod.
 * В тестах `MAIL_MAILER` переопределён на `array` (phpunit.xml), поэтому
 * здесь проверяется конфигурация майлеров, а не текущий default.
 */
test('local mailers are configured', function () {
    expect(config('mail.mailers.file.transport'))->toBe('file')
        ->and(config('mail.mailers.file.path'))->toContain('storage/app/mail')
        ->and(config('mail.mailers.mailpit.transport'))->toBe('smtp')
        ->and(config('mail.mailers.mailpit.port'))->toBe(1025)
        ->and(config('mail.mailers.mailpit.host'))->not->toBeNull();
});
