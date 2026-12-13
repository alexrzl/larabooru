<?php

namespace App\Jobs;

use App\Events\AnalyticsUpdated;
use App\Models\AnalyticsDailyAggregate;
use App\Models\AnalyticsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Агрегация аналитики за день (TZ_DEVELOPER.md, ФАЗА 8.2).
 *
 * Запускается планировщиком в 03:00 за прошедший день: считает метрики из
 * `analytics_events` и пишет их в `analytics_daily_aggregates`
 * (`unique(date, metric, dimension)` — повторный прогон перезаписывает значения,
 * поэтому джобу безопасно запускать несколько раз).
 */
#[Tries(3)]
final class AggregateDailyAnalyticsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly ?string $date = null)
    {
        // G4 ревью 2026-12-12: ночная агрегация — соединение `analytics`.
        $this->onConnection('analytics');
        $this->onQueue('analytics');
    }

    public function handle(): void
    {
        $date = $this->date ?? CarbonImmutable::now()->subDay()->toDateString();
        $start = CarbonImmutable::parse($date)->startOfDay();
        $end = $start->endOfDay();

        $metrics = [
            'posts.uploaded' => $this->countEvents('posts.uploaded', $start, $end),
            'posts.viewed' => $this->countEvents('posts.viewed', $start, $end),
            'comments.posted' => $this->countEvents('comments.posted', $start, $end),
            'searches.count' => $this->countEvents('searches.count', $start, $end),
            'users.registered' => $this->countEvents('users.registered', $start, $end),
            'users.active' => AnalyticsEvent::query()
                ->whereBetween('created_at', [$start, $end])
                ->whereNotNull('user_id')
                ->distinct()
                ->count('user_id'),
        ];

        foreach ($metrics as $metric => $value) {
            AnalyticsDailyAggregate::query()->updateOrCreate(
                ['date' => $date, 'metric' => $metric, 'dimension' => ''],
                ['value' => $value],
            );
        }

        $broadcast = [];

        foreach ($metrics as $metric => $value) {
            $broadcast[] = ['metric' => $metric, 'dimension' => '', 'value' => $value];
        }

        // Дашборд в реальном времени (канал `admin.dashboard`, ADR-0021).
        AnalyticsUpdated::dispatch($date, $broadcast);
    }

    private function countEvents(string $type, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return AnalyticsEvent::query()
            ->where('event_type', $type)
            ->whereBetween('created_at', [$start, $end])
            ->count();
    }
}
