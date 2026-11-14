<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * job_tasks — пользовательские длительные задачи с прогрессом (TZ_AI.md 2.10, TZ_DEVELOPER.md 3.2).
 * `status` — varchar без CHECK: полный список значений в ТЗ не задан (известно только `failed`, 6.5),
 * значения дополняются на Фазе 3/6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_tasks', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->string('status', 16)->default('pending');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->jsonb('data')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_tasks');
    }
};
