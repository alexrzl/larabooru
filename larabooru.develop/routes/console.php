<?php

use App\Jobs\AggregateDailyAnalyticsJob;
use App\Jobs\FlushAnalyticsBufferJob;
use App\Jobs\PruneAnalyticsEventsJob;
use App\Jobs\RecomputeAllCountersJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Ночной пересчёт счётчиков (TZ_DEVELOPER.md 4.3, Фаза 4).
Schedule::job(new RecomputeAllCountersJob)
    ->dailyAt('04:00')
    ->name('recompute-all-counters')
    ->withoutOverlapping();

// Сверка денормализованных тегов (B3 ревью 2026-12-12): ночной пересчёт
// счётчиков чинит только `tags.post_count`, а `posts.tags_array` после
// упавших/пропущенных джоб мог разъехаться с `post_tag`. Запуск после
// пересчёта счётчиков, только `--fix`.
Schedule::command('tags:reconcile-arrays --fix')
    ->dailyAt('04:15')
    ->name('reconcile-tag-arrays')
    ->withoutOverlapping();

// Аналитика (ФАЗА 8.2): агрегация прошедшего дня и чистка сырых событий.
Schedule::job(new AggregateDailyAnalyticsJob)
    ->dailyAt((string) config('analytics.aggregate_at', '03:00'))
    ->name('aggregate-daily-analytics')
    ->withoutOverlapping();

Schedule::job(new PruneAnalyticsEventsJob)
    ->dailyAt((string) config('analytics.prune_at', '04:30'))
    ->name('prune-analytics-events')
    ->withoutOverlapping();

// G3 ревью 2026-12-12: сброс Redis-буфера аналитики — пачкой раз в минуту.
Schedule::job(new FlushAnalyticsBufferJob)
    ->everyMinute()
    ->name('flush-analytics-buffer')
    ->withoutOverlapping();

// Медиа (Д1 пост-ревью): брошенные `tmp/*` после падений job обработки.
Schedule::command('media:prune-temporary')
    ->hourly()
    ->withoutOverlapping()
    ->name('prune-temporary-media');

// Медиа (волна 14): осиротевшие файлы — без строк в `post_files`/`post_frames`/
// `user_profiles.avatar_path`. Ручной запуск по умолчанию — отчёт; здесь явно
// `--delete`: перенос в карантин + чистка наборов старше TTL.
Schedule::command('media:prune-orphans --delete')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->name('prune-orphan-media');
