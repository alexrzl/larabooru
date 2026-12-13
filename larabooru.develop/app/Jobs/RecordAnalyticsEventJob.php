<?php

namespace App\Jobs;

use App\Models\AnalyticsEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Запись аналитического события (TZ_DEVELOPER.md, ФАЗА 8.1).
 *
 * Отдельная джоба, потому что `track()` вызывается из горячего пути запроса:
 * сама вставка в `analytics_events` выполняется воркером.
 */
#[Tries(3)]
final class RecordAnalyticsEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $properties
     */
    public function __construct(
        public readonly string $eventType,
        public readonly ?int $userId = null,
        public readonly ?string $subjectType = null,
        public readonly ?int $subjectId = null,
        public readonly array $properties = [],
        public readonly ?string $sessionHash = null,
        public readonly ?string $ipHash = null,
    ) {
        // G4 ревью 2026-12-12: аналитика — соединение `analytics` (retry 360 с).
        $this->onConnection('analytics');
        $this->onQueue('analytics');
    }

    public function handle(): void
    {
        AnalyticsEvent::query()->create([
            'event_type' => $this->eventType,
            'user_id' => $this->userId,
            'session_hash' => $this->sessionHash,
            'subject_type' => $this->subjectType,
            'subject_id' => $this->subjectId,
            'properties' => $this->properties,
            'ip_hash' => $this->ipHash,
            'created_at' => now(),
        ]);
    }
}
