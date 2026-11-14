<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * history_changes — изменения отдельных полей в рамках истории (TZ_AI.md 2.12).
 * Append-only: только created_at. FK только на histories (cascade) —
 * `remote_id`/`previous_id` намеренно без FK, чтобы аудит не терялся.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('history_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('history_id')->constrained('histories')->cascadeOnDelete();
            $table->string('column_name');
            $table->unsignedBigInteger('remote_id')->nullable();
            $table->string('table_name')->nullable();
            $table->text('value')->nullable();
            $table->unsignedBigInteger('previous_id')->nullable();
            $table->jsonb('value_array')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('history_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('history_changes');
    }
};
