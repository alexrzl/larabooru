<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * comments — комментарии к постам (TZ_AI.md 2.5, TZ_DEVELOPER.md 4.5).
 * Append-only: только created_at. GIN(search_vector) — чек-лист 4.5.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('ip_addr', 45)->nullable();
            $table->boolean('is_spam')->default(false);
            $table->tsvector('search_vector')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['post_id', 'created_at']);
        });

        DB::statement('CREATE INDEX comments_search_vector_gin ON comments USING gin (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
