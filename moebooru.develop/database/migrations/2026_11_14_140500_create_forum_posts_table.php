<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * forum_posts — сообщения форума (TZ_AI.md 2.5).
 * Append-only: только created_at. `parent_id` — ответ на сообщение (self-FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_posts', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('topic_id')->constrained('forum_topics')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('forum_posts')->nullOnDelete();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->tsvector('search_vector')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['topic_id', 'created_at']);
        });

        DB::statement('CREATE INDEX forum_posts_search_vector_gin ON forum_posts USING gin (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_posts');
    }
};
