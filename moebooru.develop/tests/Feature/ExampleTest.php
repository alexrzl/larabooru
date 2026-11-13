<?php

use Inertia\Testing\AssertableInertia as Assert;

/**
 * Приёмка AI-Фазы 1 (п. 1.1): `/` рендерит Svelte-компонент через Inertia.
 */
test('root renders the Dashboard Inertia page', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
});
