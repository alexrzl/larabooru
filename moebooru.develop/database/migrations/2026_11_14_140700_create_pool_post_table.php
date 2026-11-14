<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pool_post — состав пула с порядком (TZ_AI.md 2.6).
 * unique(pool_id, post_id) — пост входит в пул один раз; `sequence` задаёт порядок.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pool_post', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pool_id')->constrained('pools')->cascadeOnDelete();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->unsignedInteger('sequence')->default(0);

            $table->unique(['pool_id', 'post_id']);
            $table->index(['pool_id', 'sequence']);
            $table->index('post_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pool_post');
    }
};
