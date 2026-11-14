<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * post_tag_histories — история изменений тегов поста (TZ_AI.md 2.2).
 * Append-only: только created_at. Заполняет UpdatePostTagsAction (6.2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_tag_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['post_id', 'created_at']);
        });

        // text[] — сырым SQL (Laravel не поддерживает массивы)
        DB::statement("ALTER TABLE post_tag_histories ADD COLUMN tags_before text[] NOT NULL DEFAULT '{}'");
        DB::statement("ALTER TABLE post_tag_histories ADD COLUMN tags_after text[] NOT NULL DEFAULT '{}'");
    }

    public function down(): void
    {
        Schema::dropIfExists('post_tag_histories');
    }
};
