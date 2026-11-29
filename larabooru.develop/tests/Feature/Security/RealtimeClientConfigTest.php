<?php

use App\Support\Realtime\ReverbClient;

/**
 * D9/D10 ревью 2026-11-28: клиентский конфиг Reverb приходит с сервера
 * (`<meta name="reverb-config">`), а CSP `connect-src` разрешает WebSocket.
 *
 * Раньше `VITE_REVERB_*` запекались в бандл на сборке: prod-образ собирался из
 * `.env.example` и получал dev-ключ и `ws://localhost:8080`.
 */
test('reverb client payload is null when the key is not configured', function () {
    config(['reverb.apps.apps.0.key' => '']);

    expect(ReverbClient::payload())->toBeNull()
        ->and(ReverbClient::connectSources(request()))->toBe([]);
});

test('reverb client payload exposes configured public address', function () {
    config([
        'reverb.apps.apps.0.key' => 'test-key',
        'reverb.client.host' => 'ws.example.test',
        'reverb.client.port' => 8080,
        'reverb.client.scheme' => 'http',
    ]);

    expect(ReverbClient::payload())->toBe([
        'key' => 'test-key',
        'host' => 'ws.example.test',
        'port' => 8080,
        'scheme' => 'http',
    ])->and(ReverbClient::websocketOrigin(request()))
        ->toBe('ws://ws.example.test:8080');
});

test('reverb client falls back to the request origin when public address is empty', function () {
    config([
        'reverb.apps.apps.0.key' => 'test-key',
        'reverb.client.host' => null,
        'reverb.client.port' => null,
        'reverb.client.scheme' => null,
    ]);

    expect(ReverbClient::payload())->toBe([
        'key' => 'test-key',
        'host' => null,
        'port' => null,
        'scheme' => null,
    ])->and(ReverbClient::websocketOrigin(request()))->toBe('ws://localhost:8000');
});

test('the page ships the runtime reverb config instead of baked vite variables', function () {
    config(['reverb.apps.apps.0.key' => 'runtime-key']);

    $html = $this->get('/login')->assertOk()->getContent();

    expect($html)
        ->toContain('name="reverb-config"')
        ->toContain('runtime-key')
        ->not->toContain('VITE_REVERB');
});

test('the page ships null when reverb is not configured', function () {
    config(['reverb.apps.apps.0.key' => '']);

    expect($this->get('/login')->assertOk()->getContent())
        ->toContain('name="reverb-config" content="null"');
});

test('the csp connect-src allows the reverb websocket origin', function () {
    config([
        'reverb.apps.apps.0.key' => 'test-key',
        'reverb.client.host' => 'ws.example.test',
        'reverb.client.port' => 8080,
        'reverb.client.scheme' => 'http',
    ]);

    $csp = (string) $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');

    expect($csp)->toContain("connect-src 'self' ws://ws.example.test:8080");
});

test('the csp connect-src allows the same-origin websocket by default', function () {
    config([
        'reverb.apps.apps.0.key' => 'test-key',
        'reverb.client.host' => null,
        'reverb.client.port' => null,
        'reverb.client.scheme' => null,
    ]);

    $csp = (string) $this->get('/login')->assertOk()->headers->get('Content-Security-Policy');

    expect($csp)->toContain("connect-src 'self' ws://localhost:8000");
});
