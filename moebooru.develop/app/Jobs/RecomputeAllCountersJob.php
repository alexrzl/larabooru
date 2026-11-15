<?php

namespace App\Jobs;

use App\Services\Counters\CountersService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Ночной пересчёт денормализованных счётчиков (TZ_DEVELOPER.md 4.3, Фаза 4).
 *
 * Страховка от расхождений: изменения состава пулов (`attach`/`detach`) не вызывают
 * событий моделей, плюс возможны ручные правки в БД. Расписание — `routes/console.php`.
 */
#[Tries(3)]
final class RecomputeAllCountersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct()
    {
        $this->onQueue('default');
    }

    public function handle(CountersService $counters): void
    {
        $counters->recomputeAll();
    }
}
