<?php

namespace App\Support\Postgres;

use Illuminate\Support\Facades\DB;

/**
 * Предел времени выполнения поискового запроса (С11 пост-ревью 2026-11-23).
 *
 * `statement_timeout` в PostgreSQL обрывает запрос, который не уложился в отведённое
 * время. Без него патологический поиск (сотни термов, широкий `tags_array &&`)
 * занимает соединение до конца `max_execution_time` PHP, а очередь запросов растёт.
 *
 * Ставится на текущее соединение перед поиском, а не глобально: обычные запросы
 * (загрузка, модерация) не должны падать по таймауту. Значение — в
 * `config/database.php` (`connections.pgsql.statement_timeout`).
 */
final class StatementTimeout
{
    public static function apply(): void
    {
        $milliseconds = (int) config('database.connections.pgsql.statement_timeout', 0);

        if ($milliseconds <= 0) {
            return;
        }

        $connection = DB::connection();

        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        // Значение приводится к int выше, поэтому подстановка в SQL безопасна.
        $connection->statement('SET statement_timeout = '.$milliseconds);
    }
}
