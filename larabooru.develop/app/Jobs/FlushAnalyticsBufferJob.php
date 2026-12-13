<?php

namespace App\Jobs;

use App\Models\AnalyticsEvent;
use App\Services\Analytics\AnalyticsBufferContract;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Сброс Redis-буфера аналитики в `analytics_events` (G3 ревью 2026-12-12).
 *
 * Запускается раз в минуту из расписания. Уникальность (`ShouldBeUnique`)
 * не даёт двум воркерам одновременно вычитать один и тот же список и вставить
 * дубли; пачка ограничена `analytics.buffer.chunk`, за проход — до 10 пачек.
 */
#[Tries(3)]
#[Timeout(120)]
final class FlushAnalyticsBufferJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const MAX_BATCHES = 10;

    public function __construct()
    {
        // G4: аналитика живёт на соединении `analytics` (retry_after 360 с).
        $this->onConnection('analytics');
        $this->onQueue('analytics');
    }

    public function uniqueId(): string
    {
        return 'analytics-buffer-flush';
    }

    public function handle(AnalyticsBufferContract $buffer): void
    {
        $chunk = max(1, (int) config('analytics.buffer.chunk', 500));

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $events = $buffer->drain($chunk);

            if ($events === []) {
                return;
            }

            $rows = array_map(static fn (array $event): array => [
                'event_type' => (string) ($event['event_type'] ?? ''),
                'user_id' => isset($event['user_id']) ? (int) $event['user_id'] : null,
                'session_hash' => $event['session_hash'] ?? null,
                'subject_type' => $event['subject_type'] ?? null,
                'subject_id' => isset($event['subject_id']) ? (int) $event['subject_id'] : null,
                'properties' => json_encode($event['properties'] ?? [], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                'ip_hash' => $event['ip_hash'] ?? null,
                'created_at' => $event['created_at'] ?? now()->toDateTimeString(),
            ], $events);

            AnalyticsEvent::query()->insert($rows);

            if (count($events) < $chunk) {
                return;
            }
        }
    }
}
