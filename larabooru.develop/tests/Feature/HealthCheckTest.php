<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

test('health check returns ok with all checks', function () {
    $this->get(route('health'))
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        // D3: версия выкладки видна снаружи — стейл-образ заметен сразу.
        ->assertJsonPath('version', config('app.version'))
        ->assertJsonPath('checks.database.ok', true)
        ->assertJsonPath('checks.disk.ok', true)
        ->assertJsonStructure([
            'status',
            'version',
            'checks' => ['database', 'redis', 'disk', 'queue'],
        ]);
});

test('health check returns 503 when the database is unavailable', function () {
    $original = config('database.connections.pgsql');

    // Ломаем подключение на время запроса и обязательно возвращаем конфиг обратно,
    // иначе RefreshDatabase не сможет откатить транзакцию.
    config([
        'database.connections.pgsql.host' => '127.0.0.1',
        'database.connections.pgsql.port' => 1,
        'database.connections.pgsql.connect_timeout' => 1,
    ]);
    DB::purge('pgsql');

    try {
        $this->get(route('health'))
            ->assertStatus(503)
            ->assertJsonPath('status', 'fail')
            ->assertJsonPath('checks.database.ok', false);
    } finally {
        config(['database.connections.pgsql' => $original]);
        DB::purge('pgsql');
    }
});

// С7 пост-ревью 2026-11-23: маршрут публичный, поэтому наружу — только `ok`/`fail`.
// Текст исключения, размер очереди и остаток диска уходят в лог, а не в ответ.
test('health check does not leak exception text, queue size or disk space', function () {
    $original = config('database.connections.pgsql');

    config([
        'database.connections.pgsql.host' => '127.0.0.1',
        'database.connections.pgsql.port' => 1,
        'database.connections.pgsql.connect_timeout' => 1,
    ]);
    DB::purge('pgsql');

    try {
        $response = $this->get(route('health'));
        $response->assertStatus(503);

        $body = $response->getContent();

        expect($body)
            ->not->toContain('SQLSTATE')
            ->not->toContain('Connection refused')
            ->not->toContain('free_mb')
            ->not->toContain('min_free_mb')
            ->not->toContain('"size"');

        // У каждой проверки остаётся только флаг `ok`.
        foreach (['database', 'redis', 'disk', 'queue'] as $check) {
            expect(array_keys($response->json("checks.{$check}")))->toBe(['ok']);
        }
    } finally {
        config(['database.connections.pgsql' => $original]);
        DB::purge('pgsql');
    }
});

test('health check logs failed check details', function () {
    Log::spy();

    $original = config('database.connections.pgsql');

    config([
        'database.connections.pgsql.host' => '127.0.0.1',
        'database.connections.pgsql.port' => 1,
        'database.connections.pgsql.connect_timeout' => 1,
    ]);
    DB::purge('pgsql');

    try {
        $this->get(route('health'))->assertStatus(503);

        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message, array $context): bool => $message === 'health check failed'
                && isset($context['checks']['database']['error']));
    } finally {
        config(['database.connections.pgsql' => $original]);
        DB::purge('pgsql');
    }
});
