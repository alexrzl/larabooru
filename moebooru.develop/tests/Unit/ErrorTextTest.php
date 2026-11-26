<?php

use App\Support\Errors\ErrorText;

/**
 * С22 пост-ревью 2026-11-23: абсолютные пути в текстах ошибок задач маскируются.
 */
test('unix absolute paths are reduced to the file name', function () {
    expect(ErrorText::sanitize('/var/www/html/storage/app/media/tmp/abc123.webp: failed to load'))
        ->toBe('…/abc123.webp: failed to load');
});

test('windows absolute paths with spaces are reduced to the file name', function () {
    expect(ErrorText::sanitize('D:\Work folder\AI Projects\larabooru\storage\a.jpg error'))
        ->toBe('…/a.jpg error');
});

test('urls and plain text are left untouched', function () {
    expect(ErrorText::sanitize('https://example.com/foo/bar.jpg returned 500'))
        ->toBe('https://example.com/foo/bar.jpg returned 500')
        ->and(ErrorText::sanitize('boom'))->toBe('boom')
        ->and(ErrorText::sanitize(null))->toBe(ErrorText::FALLBACK);
});

test('long messages are truncated', function () {
    expect(mb_strlen(ErrorText::sanitize(str_repeat('a', 2500))))->toBe(2000)
        ->and(mb_strlen(ErrorText::sanitize(str_repeat('a', 10), 5)))->toBe(5);
});
