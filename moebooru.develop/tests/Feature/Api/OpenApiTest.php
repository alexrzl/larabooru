<?php

/**
 * AI-Фаза 7 (документация): OpenAPI из маршрутов + HTML `/docs`.
 *
 * Scribe не используется (нужен `composer require` с сетью) — спецификация
 * генерируется из зарегистрированных маршрутов `api/v1/*`.
 */
test('the openapi spec lists implemented api paths', function () {
    $json = $this->getJson('/api/v1/openapi.json')->assertOk()->json();

    expect(array_keys($json['paths']))->toContain('/api/v1/posts', '/api/v1/tags', '/api/v1/dmails', '/api/v1/admin/bans')
        ->and($json['components']['securitySchemes']['bearerAuth']['scheme'])->toBe('bearer')
        ->and($json['paths']['/api/v1/posts']['get']['tags'][0])->toBe('posts')
        ->and($json['paths']['/api/v1/posts']['get']['security'])->toBe([])
        ->and($json['paths']['/api/v1/dmails']['get']['security'][0]['bearerAuth'])->toBe([])
        ->and($json['info']['version'])->toBe('1.0.0');
});

test('the docs page renders the endpoint table', function () {
    $this->get('/docs')
        ->assertOk()
        ->assertSee('API v1', false)
        ->assertSee('/api/v1/posts', false)
        ->assertSee('публично', false);
});
