<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ip_logs — журнал IP пользователя (TZ_AI.md 2.1).
 * Append-only: только created_at. FK set null — журнал переживает удаление пользователя.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_addr', 45);
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('ip_addr');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_logs');
    }
};
