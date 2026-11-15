<?php

namespace App\Observers;

use App\Models\Pool;
use App\Services\Counters\CountersService;

/**
 * Счётчик постов пула (TZ_DEVELOPER.md 4.3, Фаза 4).
 *
 * Изменения состава пула (`attach`/`detach`) не вызывают событий моделей,
 * поэтому `post_count` после них пересчитывает вызывающий код (Actions Фазы 6)
 * через `CountersService::recomputePools()`, а расхождения устраняет ночной
 * `RecomputeAllCountersJob`.
 */
final class PoolObserver
{
    public function __construct(private readonly CountersService $counters) {}

    public function saved(Pool $pool): void
    {
        $this->counters->recomputePools([$pool->id]);
    }
}
