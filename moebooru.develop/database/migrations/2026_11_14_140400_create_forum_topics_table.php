<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * forum_topics — темы форума (TZ_AI.md 2.5).
 * Append-only: только created_at. GIN(search_vector) — чек-лист 4.5.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forum_topics', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('title');
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_sticky')->default(false);
            $table->boolean('is_locked')->default(false);
            $table->unsignedInteger('response_count')->default(0);
            $table->tsvector('search_vector')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['is_sticky', 'created_at']);
        });

        DB::statement('CREATE INDEX forum_topics_search_vector_gin ON forum_topics USING gin (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('forum_topics');
    }
};
