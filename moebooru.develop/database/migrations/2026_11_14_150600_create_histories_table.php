<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * histories — группировка изменений для аудита (TZ_AI.md 2.12, TZ_DEVELOPER.md 4.3).
 * Append-only: только created_at. FK нет (в т.ч. user_id) — аудит переживает удаление пользователя.
 * `group_by_id` + `group_by_table` — полиморфная связь с изменённой сущностью.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('group_by_id')->nullable();
            $table->string('group_by_table')->nullable();
            $table->jsonb('aux')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['group_by_table', 'group_by_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('histories');
    }
};
