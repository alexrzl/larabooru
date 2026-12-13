<?php

namespace App\Services\Analytics;

/**
 * Контракт буфера аналитики (G3 ревью 2026-12-12).
 *
 * Отдельный интерфейс, чтобы `AnalyticsService` и `FlushAnalyticsBufferJob`
 * зависели от поведения, а тесты могли подменить Redis-реализацию.
 */
interface AnalyticsBufferContract
{
    /**
     * @param  array<string, mixed>  $event
     * @return bool false — буфер недоступен, вызывающий откатывается на очередь
     */
    public function push(array $event): bool;

    /**
     * @return list<array<string, mixed>>
     */
    public function drain(int $limit = 500): array;

    public function size(): int;
}
