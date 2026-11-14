<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * posts — эталонная таблица схемы (TZ_DEVELOPER.md 4.2).
 *
 * CHECK-констрейнты, `text[]` и индексы GIN / btree(DESC) создаются сырым SQL:
 * Laravel Schema Builder их не поддерживает (jsonb и tsvector — поддерживает).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source')->nullable();
            $table->char('md5', 32)->unique();
            $table->string('file_ext', 10);
            $table->bigInteger('file_size');
            $table->integer('width');
            $table->integer('height');
            $table->string('rating', 16);
            $table->string('status', 16)->default('pending');
            $table->foreignId('parent_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->boolean('has_children')->default(false);
            $table->integer('score')->default(0);
            $table->integer('favorites_count')->default(0);
            $table->boolean('is_warehoused')->default(false);
            $table->text('tags_string')->default('');
            $table->tsvector('search_vector')->nullable();
            $table->integer('frames_count')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE posts ADD COLUMN tags_array text[] NOT NULL DEFAULT '{}'");

        // ENUM через check-constraint на varchar (4.1)
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_rating_check CHECK (rating IN ('safe','questionable','explicit'))");
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_status_check CHECK (status IN ('pending','active','flagged','deleted'))");

        // Индексы (4.2, чек-лист 4.5)
        DB::statement('CREATE INDEX posts_tags_array_gin ON posts USING gin (tags_array)');
        DB::statement('CREATE INDEX posts_search_vector_gin ON posts USING gin (search_vector)');
        DB::statement('CREATE INDEX posts_status_created_at_index ON posts (status, created_at DESC)');
        DB::statement('CREATE INDEX posts_user_id_index ON posts (user_id)');
        // дополнительно к 4.5: индекс под self-FK parent_id (дерево постов)
        DB::statement('CREATE INDEX posts_parent_id_index ON posts (parent_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
