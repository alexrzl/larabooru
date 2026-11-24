<?php

/**
 * Клиентский IP за прокси (С1 пост-ревью 2026-11-23).
 *
 * До фикса `trustProxies` не был настроен, `$request->ip()` возвращал IP контейнера
 * nginx, и все гости делили один счётчик лимитов: `search` 30/мин, `api` 60/мин,
 * а `login` (5/мин) и `register`/`forgot-password` (3/час) становились глобальными.
 */
test('the client ip is read from X-Forwarded-For behind the proxy', function () {
    $first = ['X-Forwarded-For' => '203.0.113.7'];

    // 30 запросов в минуту на /posts — лимитер `search` считает по IP.
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->withHeaders($first)->get('/posts')->assertOk();
    }

    $this->withHeaders($first)->get('/posts')->assertStatus(429);

    // Другой клиентский IP — свой счётчик (до фикса оба делили IP контейнера nginx).
    $this->withHeaders(['X-Forwarded-For' => '198.51.100.9'])->get('/posts')->assertOk();
});

/**
 * Проверка Host (С3) в тестах намеренно не проверяется: Laravel включает
 * `TrustHosts` только вне `local`/`testing` (`TrustHosts::shouldSpecifyTrustedHosts`),
 * иначе разработка и тесты требовали бы Host строго из `APP_URL`. В prod защита
 * работает — это подтверждается смоуком prod-контура (`docs/deploy.md`):
 * запрос с чужим `Host` получает 400.
 */
