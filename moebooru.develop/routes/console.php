<?php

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
