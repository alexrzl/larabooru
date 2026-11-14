<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tag_subscriptions — подписки на теги (TZ_AI.md 2.1, TZ_DEVELOPER.md Фаза 5).
 * cached_post_ids — jsonb-кэш подходящих постов (обновляет job/сервис).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->text('tag_query');
            $table->jsonb('cached_post_ids')->nullable();
            $table->boolean('is_visible_on_profile')->default(false);
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_subscriptions');
    }
};
