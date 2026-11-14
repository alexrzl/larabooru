<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tags — теги (TZ_DEVELOPER.md 4.3, 4.5; формат имён — ADR-0010).
 * GIN(search_vector), btree(category), btree(post_count DESC).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('category', 16)->default('general');
            $table->integer('post_count')->default(0);
            $table->integer('safe_post_count')->default(0);
            $table->jsonb('cached_related')->nullable();
            $table->timestamp('cached_related_expires_at')->nullable();
            $table->boolean('is_ambiguous')->default(false);
            $table->tsvector('search_vector')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE tags ADD CONSTRAINT tags_category_check CHECK (category IN ('general','artist','copyright','character','meta'))");

        DB::statement('CREATE INDEX tags_search_vector_gin ON tags USING gin (search_vector)');
        DB::statement('CREATE INDEX tags_category_index ON tags (category)');
        DB::statement('CREATE INDEX tags_post_count_index ON tags (post_count DESC)');
    }

    public function down(): void
    {
        Schema::dropIfExists('tags');
    }
};
