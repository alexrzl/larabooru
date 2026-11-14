<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * dmails — личные сообщения (TZ_AI.md 2.8, TZ_DEVELOPER.md 4.5).
 * Append-only: только created_at. Индекс (to_id, has_seen) — чек-лист 4.5 (входящие непрочитанные).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dmails', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('thread_id')->constrained('dmail_threads')->cascadeOnDelete();
            $table->foreignId('from_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('has_seen')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index(['to_id', 'has_seen']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dmails');
    }
};
