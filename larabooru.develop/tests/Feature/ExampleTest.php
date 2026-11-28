<?php

use Inertia\Testing\AssertableInertia as Assert;

/**
 * Приёмка AI-Фазы 1 (п. 1.1) и Фазы 7.3: `/` рендерит Svelte-компонент через Inertia.
 *
 * Стартовая страница давно не «Dashboard» из starter kit: `HomeController::index()`
 * по умолчанию делегирует ленте постов (`pages/posts/Index.svelte`), а режим
 * буру-счётчика (`Home`) включается настройкой `home_mode` в админке
 * (см. `HomeModesTest`).
 */
test('root renders the feed page', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('posts/Index')
        ->has('posts.data'));
});
