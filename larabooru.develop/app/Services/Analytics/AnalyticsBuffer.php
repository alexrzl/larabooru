<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * Буфер аналитических событий в Redis (G3 ревью 2026-12-12).
 *
 * `track()` вызывается из горячего пути запроса, поэтому события не пишутся в БД
 * сразу: они уходят в список `{ANALYTICS_BUFFER_KEY}` через `RPUSH`, а раз в
 * минуту `FlushAnalyticsBufferJob` забирает пачку и делает один `INSERT`.
 *
 * Если Redis недоступен, `push()` возвращает `false` — вызывающий откатывается
 * на прежний путь (`RecordAnalyticsEventJob`), то есть аналитика не теряется.
 */
final class AnalyticsBuffer implements AnalyticsBufferContract
{
    private function key(): string
    {
        return (string) config('analytics.buffer.key', 'analytics:buffer');
    }

    /**
     * @param  array<string, mixed>  $event
     */
    public function push(array $event): bool
    {
        try {
            Redis::connection()->rpush(
                $this->key(),
                json_encode($event, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            );

            return true;
        } catch (Throwable $exception) {
            Log::warning('analytics_buffer_unavailable', ['message' => $exception->getMessage()]);

            return false;
        }
    }

    /**
     * Забирает до `$limit` событий из начала списка.
     *
     * `LTRIM($limit, -1)` оставляет всё, что успело добавиться, пока читали:
     * `RPUSH` пишет в конец, поэтому новые события не теряются. Дубли исключает
     * уникальность flush-джобы (`ShouldBeUnique`).
     *
     * @return list<array<string, mixed>>
     */
    public function drain(int $limit = 500): array
    {
        try {
            $connection = Redis::connection();
            $raw = $connection->lrange($this->key(), 0, $limit - 1);

            if (! is_array($raw) || $raw === []) {
                return [];
            }

            $connection->ltrim($this->key(), $limit, -1);

            $events = [];

            foreach ($raw as $item) {
                $decoded = json_decode((string) $item, true);

                if (is_array($decoded)) {
                    $events[] = $decoded;
                }
            }

            return $events;
        } catch (Throwable $exception) {
            Log::warning('analytics_buffer_drain_failed', ['message' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * Сколько событий ждёт сброса (диагностика; при недоступном Redis — 0).
     */
    public function size(): int
    {
        try {
            return (int) Redis::connection()->llen($this->key());
        } catch (Throwable) {
            return 0;
        }
    }
}
