<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * user_settings — настройки пользователя (TZ_AI.md 2.1).
 * Дефолты соответствуют оригинальному Moebooru (согласовано 2026-11-14).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('per_page')->default(20);
            $table->string('default_image_size', 16)->default('sample');
            $table->boolean('show_samples')->default(true);
            $table->boolean('hide_ads')->default(false);
            $table->boolean('receive_dmails')->default(true);
            $table->string('comment_filter')->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};
