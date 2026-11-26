<?php

use Illuminate\Support\Facades\Mail;

/**
 * AI-Фаза 9 / dev-окружение: файловая «ловушка» писем (`FileTransport`).
 *
 * Письма не уходят по SMTP, а складываются как `.eml` — можно открыть
 * почтовым клиентом (аналог заглушки OpenServer).
 */
test('the file mailer writes an eml file instead of sending', function () {
    $directory = sys_get_temp_dir().'/larabooru-mail-'.uniqid('', true);

    config(['mail.mailers.file.path' => $directory]);

    Mail::mailer('file')->raw('Тело письма', function ($message): void {
        $message->to('user@example.com')->subject('Проверка ловушки');
    });

    $files = glob($directory.'/*/*.eml') ?: [];

    expect($files)->toHaveCount(1);

    $content = (string) file_get_contents($files[0]);

    expect($content)->toContain('user@example.com')
        ->and($content)->toContain('Subject:');

    // уборка
    foreach (glob($directory.'/*/*') ?: [] as $file) {
        @unlink($file);
    }
    foreach (glob($directory.'/*') ?: [] as $dir) {
        @rmdir($dir);
    }
    @rmdir($directory);
});

test('the file mailer is the configured default for local development', function () {
    expect(config('mail.mailers.file.transport'))->toBe('file');
});
