<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * analytics_events — события аналитики (TZ_AI.md 2.11, TZ_DEVELOPER.md 4.3).
 * Append-only: только created_at + BRIN(created_at) — чек-лист 4.3.
 * FK нет (в т.ч. для user_id): аудит должен переживать удаление пользователя (согласовано).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('session_hash')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('properties')->nullable();
            $table->string('ip_hash')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('event_type');
        });

        // BRIN по времени — дешёвый индекс для больших append-only таблиц
        DB::statement('CREATE INDEX analytics_events_created_at_brin ON analytics_events USING brin (created_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};
