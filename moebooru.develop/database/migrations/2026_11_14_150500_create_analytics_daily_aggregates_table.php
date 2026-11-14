<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * analytics_daily_aggregates — дневные агрегаты аналитики (TZ_AI.md 2.11).
 * Заполняет AggregateDailyAnalyticsJob (03:00). `dimension` — NOT NULL DEFAULT '',
 * иначе PostgreSQL не дедуплицирует строки с NULL в unique-индексе.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_daily_aggregates', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('metric');
            $table->string('dimension')->default('');
            $table->bigInteger('value')->default(0);
            $table->timestamps();

            $table->unique(['date', 'metric', 'dimension']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_aggregates');
    }
};
