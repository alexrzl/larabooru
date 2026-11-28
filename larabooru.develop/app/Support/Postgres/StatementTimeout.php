<?php

namespace App\Support\Postgres;

use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Предел времени выполнения поискового запроса (С11 пост-ревью 2026-11-23).
 *
 * `statement_timeout` в PostgreSQL обрывает запрос, который не уложился в отведённое
 * время. Без него патологический поиск (сотни термов, широкий `tags_array &&`)
 * занимает соединение до конца `max_execution_time` PHP, а очередь запросов растёт.
 *
 * Лимит действует только на время callback'а и снимается в `finally`: раньше
 * `SET` оставался на сессии и на долгоживущем соединении (Horizon, повторные
 * запросы в одном процессе) уезжал в следующие запросы (B24 ревью 2026-11-28),
 * а `PostSearchService::baseQuery()` навешивал его на рендер обычной страницы
 * поста через `relatedPosts()` (§3.5). Значение — в `config/database.php`
 * (`connections.pgsql.statement_timeout`).
 */
final class StatementTimeout
{
    /**
     * Выполняет callback под лимитом `statement_timeout` и гарантированно
     * возвращает соединению прежнее значение.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(Closure $callback): mixed
    {
        $milliseconds = (int) config('database.connections.pgsql.statement_timeout', 0);

        $connection = DB::connection();

        if ($milliseconds <= 0 || $connection->getDriverName() !== 'pgsql') {
            return $callback();
        }

        // RESET вернул бы дефолт роли/кластера (он может быть не нулевым),
        // поэтому запоминаем именно текущее значение сессии. Читаем с write-PDO:
        // `SET` ниже уходит именно туда (при read/write split значения различаются).
        $previous = (string) $connection->scalar("select current_setting('statement_timeout')", [], false);

        // Значение приводится к int выше, поэтому подстановка в SQL безопасна.
        $connection->statement('SET statement_timeout = '.$milliseconds);

        try {
            return $callback();
        } finally {
            // `SET` транзакционен: если запрос упал внутри транзакции и она
            // откатится, лимит снимется сам. Ошибку сброса не выпускаем наружу,
            // чтобы не подменить исходное исключение (например, таймаут запроса).
            try {
                $connection->select("select set_config('statement_timeout', ?, false)", [$previous], false);
            } catch (Throwable) {
                // Соединение в аварийном состоянии — откат транзакции всё снимет.
            }
        }
    }
}
