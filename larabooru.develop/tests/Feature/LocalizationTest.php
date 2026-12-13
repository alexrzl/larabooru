<?php

use Inertia\OnceProp;
use Inertia\Testing\AssertableInertia as Assert;

test('root page is served in Russian', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        // / в режиме по умолчанию отдаёт список постов (главная переключается в админке).
        ->component('posts/Index')
        ->where('locale', 'ru'),
    );

    $response->assertSee('lang="ru"', false);

    $props = $response->viewData('page')['props'];

    expect($props['translations']['common.welcome'])->toBe('Добро пожаловать');
});

test('translations come from lang files of the current locale', function () {
    $props = $this->get(route('home'))->viewData('page')['props'];

    expect($props['translations'])
        ->toHaveKey('common.save', 'Сохранить')
        ->toHaveKey('validation.required', 'Поле :attribute обязательно для заполнения.')
        ->toHaveKey('auth.failed', 'Неверный e-mail или пароль.');
});

test('translations are shared as an Inertia once prop', function () {
    $this->get(route('home'))->assertOk();

    // G2 ревью 2026-12-12: словарь отдаётся один раз и кэшируется клиентом,
    // а не пересылается на каждом Inertia-визите.
    expect(Inertia\Inertia::getShared('translations'))->toBeInstanceOf(OnceProp::class);
});

test('unknown translation key falls back to the key itself', function () {
    expect(__('common.does_not_exist'))->toBe('common.does_not_exist');
});

test('English locale is available as fallback', function () {
    app()->setLocale('en');

    expect(__('common.welcome'))->toBe('Welcome');
});

test('Russian validation file covers all English keys', function () {
    $en = require lang_path('en/validation.php');
    $ru = require lang_path('ru/validation.php');

    expect(array_diff(array_keys($en), array_keys($ru)))->toBe([]);
});
