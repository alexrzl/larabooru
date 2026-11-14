<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * flagged_post_details — жалобы на посты и их разбор (TZ_AI.md 2.2, TZ_DEVELOPER.md Фаза 6.5).
 * Индекс по is_resolved — очередь модерации.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flagged_post_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->boolean('is_resolved')->default(false);
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('is_resolved');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flagged_post_details');
    }
};
