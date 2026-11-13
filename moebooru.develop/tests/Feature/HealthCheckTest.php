<?php

use Illuminate\Support\Facades\DB;

test('health check returns ok with all checks', function () {
    $this->get(route('health'))
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.ok', true)
        ->assertJsonPath('checks.disk.ok', true)
        ->assertJsonStructure([
            'status',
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
