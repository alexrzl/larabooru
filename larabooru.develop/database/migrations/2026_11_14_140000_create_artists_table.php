<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * artists — художники (TZ_AI.md 2.4, согласовано 2026-11-14).
 * `alias_id` — объединённый (целевой) художник, `group_id` — группа; обе ссылки self-FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artists', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('name');
            $table->foreignId('alias_id')->nullable()->constrained('artists')->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('artists')->nullOnDelete();
            $table->foreignId('updater_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artists');
    }
};
