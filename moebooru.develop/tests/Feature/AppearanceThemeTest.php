<?php

use App\Http\Middleware\HandleAppearance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;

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

/**
 * Н10 пост-ревью 2026-11-23: значение cookie приходит от клиента, поэтому
 * вне allowlist (`config/appearance.php`) оно не должно попадать в разметку.
 */
test('root view ignores appearance values outside the allowlist', function () {
    $this->withUnencryptedCookie('appearance', 'dark" onload="alert(1)')
        ->withUnencryptedCookie('color_scheme', 'not-a-scheme')
        ->get('/')
        ->assertOk()
        ->assertSee('data-theme="default"', false)
        ->assertDontSee('alert(1)', false)
        ->assertDontSee('not-a-scheme', false);
});

/**
 * Н10: cookie-имя с массивом PHP разбирает в массив — middleware обязан
 * вернуться к значениям по умолчанию, а не падать на приведении массива к строке.
 */
test('array-valued appearance cookies fall back to defaults', function () {
    $request = Request::create('/');
    $request->cookies->set('appearance', ['dark']);
    $request->cookies->set('color_scheme', ['nord']);

    $response = (new HandleAppearance)->handle($request, fn () => response('ok'));

    expect($response->getContent())->toBe('ok')
        ->and(View::shared('appearance'))->toBe('system')
        ->and(View::shared('colorScheme'))->toBe('default');
});
