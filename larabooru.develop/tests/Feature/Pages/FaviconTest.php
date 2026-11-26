<?php

/**
 * Фавикон: только SVG (концепция G, согласовано 2026-11-26).
 *
 * Растровые `favicon.ico`/`apple-touch-icon.png` удалены: страница ссылается
 * только на `/favicon.svg` (`type="image/svg+xml"`), чтобы браузер не брал
 * устаревшую иконку фреймворка.
 */
test('the page links the svg favicon and the file is a valid svg', function () {
    $svg = (string) file_get_contents(public_path('favicon.svg'));

    expect($svg)->toStartWith('<svg')
        ->and($svg)->toContain('aria-label="Larabooru"')
        // Монолитная «L»: стойка + полка и оранжевая точка в верхнем правом углу.
        ->and($svg)->toContain('#f97316')
        ->and($svg)->toContain('<rect');

    $this->get('/login')
        ->assertOk()
        ->assertSee('<link rel="icon" href="/favicon.svg" type="image/svg+xml" sizes="any">', false)
        ->assertDontSee('/favicon.ico', false)
        ->assertDontSee('/apple-touch-icon.png', false);

    expect(public_path('favicon.ico'))->not->toBeFile()
        ->and(public_path('apple-touch-icon.png'))->not->toBeFile();
});
