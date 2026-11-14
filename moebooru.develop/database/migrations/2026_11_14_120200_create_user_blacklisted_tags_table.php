<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * user_blacklisted_tags — чёрный список тегов пользователя (TZ_AI.md 2.1).
 *
 * `tags` — нативный `text[]` (TZ_AI.md 0.2 и TZ_DEVELOPER.md 4.1: массивы только как text[]).
 * Laravel не умеет text[] через Blueprint, поэтому колонка и GIN-индекс добавляются сырым SQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_blacklisted_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE user_blacklisted_tags ADD COLUMN tags text[] NOT NULL DEFAULT '{}'");
        DB::statement('CREATE INDEX user_blacklisted_tags_tags_gin ON user_blacklisted_tags USING gin (tags)');
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blacklisted_tags');
    }
};
