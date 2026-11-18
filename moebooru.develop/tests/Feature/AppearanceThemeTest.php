<?php

/**
 * ADR-0022 — тема и палитра применяются до гидрации: `resources/views/app.blade.php`
 * читает cookie `appearance` (день/ночь) и `color_scheme` (палитра), которые
 * прокидывает `App\Http\Middleware\HandleAppearance`.
 */
test('root view applies stored appearance and color scheme', function () {
    $this->withUnencryptedCookie('appearance', 'dark')
        ->withUnencryptedCookie('color_scheme', 'nord')
        ->get('/')
        ->assertOk()
        ->assertSee('class="dark"', false)
        ->assertSee('data-theme="nord"', false);
});

test('root view falls back to system appearance and default scheme', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('data-theme="default"', false)
        ->assertDontSee('class="dark"', false);
});
