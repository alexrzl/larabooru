<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * notes — заметки на изображении (TZ_AI.md 2.7, формат геометрии — 7.3 / ADR-0011).
 * GIN(search_vector) — чек-лист 4.5; GIN(geometry jsonb_path_ops) — 4.3 (опционально).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->string('type', 16);
            $table->jsonb('geometry');
            $table->text('body')->nullable();
            $table->tsvector('search_vector')->nullable();
            $table->timestamps();

            $table->index(['post_id', 'is_active']);
        });

        DB::statement("ALTER TABLE notes ADD CONSTRAINT notes_type_check CHECK (type IN ('rectangle','point','polygon','link'))");
        DB::statement('CREATE INDEX notes_search_vector_gin ON notes USING gin (search_vector)');
        DB::statement('CREATE INDEX notes_geometry_gin ON notes USING gin (geometry jsonb_path_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
