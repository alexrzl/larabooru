<?php

use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 6, приёмка: страница `pages/Dev/UiKit.svelte` со всеми компонентами.
 *
 * Маршрут регистрируется только в local (и в тестах — `runningUnitTests()`),
 * в prod его нет; страница без props — проверяем рендер компонента.
 */
test('dev ui kit page renders in local', function () {
    $this->get('/dev/ui-kit')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dev/UiKit'));
});
