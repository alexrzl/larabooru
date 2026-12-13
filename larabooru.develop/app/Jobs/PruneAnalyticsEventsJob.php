<?php

namespace App\Jobs;

use App\Models\AnalyticsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Удаление устаревших аналитических событий (TZ_DEVELOPER.md, ФАЗА 8.2).
 *
 * Сырые события хранятся `analytics.retention_days` дней (по умолчанию 90);
 * агрегаты — бессрочно. BRIN-индекс по `created_at` ускоряет такие удаления.
 * Удаляем пакетами, чтобы не держать длинную блокировку на большой таблице.
 */
#[Tries(1)]
final class PruneAnalyticsEventsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const BATCH = 5000;

    public function __construct(public readonly ?int $days = null)
    {
        // G4 ревью 2026-12-12: чистка событий — соединение `analytics`.
        $this->onConnection('analytics');
        $this->onQueue('analytics');
    }

    public function handle(): void
    {
        $days = $this->days ?? (int) config('analytics.retention_days', 90);

        if ($days <= 0) {
            return;
        }

        $cutoff = CarbonImmutable::now()->subDays($days);

        do {
            $deleted = AnalyticsEvent::query()
                ->where('created_at', '<', $cutoff)
                ->limit(self::BATCH)
                ->delete();
        } while ($deleted > 0);
    }
}
