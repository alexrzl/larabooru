<?php

namespace App\Events;

use App\Events\Concerns\BroadcastsAsShortName;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Обновление агрегатов аналитики (TZ_DEVELOPER.md 6, ADR-0021) — приватный
 * канал `admin.dashboard` (только admin).
 *
 * Payload: `{date, metrics: [{metric, dimension, value}]}`.
 *
 * Продюсер — `AggregateDailyAnalyticsJob` Фазы 8.
 */
final class AnalyticsUpdated implements ShouldBroadcast
{
    use BroadcastsAsShortName;
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * @param  list<array{metric: string, dimension: string, value: int}>  $metrics
     */
    public function __construct(
        public readonly string $date,
        public readonly array $metrics,
    ) {}

    /**
     * @return list<PrivateChannel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.dashboard')];
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'date' => $this->date,
            'metrics' => $this->metrics,
        ];
    }
}
