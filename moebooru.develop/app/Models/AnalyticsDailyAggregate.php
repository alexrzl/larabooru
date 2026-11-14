<?php

namespace App\Models;

use Database\Factories\AnalyticsDailyAggregateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Дневной агрегат аналитики (TZ_AI.md 2.11).
 * Заполняет `AggregateDailyAnalyticsJob` (03:00, Фаза 8 разработчика).
 */
#[Fillable(['date', 'metric', 'dimension', 'value'])]
class AnalyticsDailyAggregate extends Model
{
    /** @use HasFactory<AnalyticsDailyAggregateFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'value' => 'integer',
        ];
    }
}
