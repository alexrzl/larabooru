<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pools — пулы (серии/коллекции постов) (TZ_AI.md 2.6).
 * GIN(search_vector) — чек-лист 4.5.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pools', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_public')->default(true);
            $table->unsignedInteger('post_count')->default(0);
            $table->tsvector('search_vector')->nullable();
            $table->timestamps();

            $table->index('name');
        });

        DB::statement('CREATE INDEX pools_search_vector_gin ON pools USING gin (search_vector)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pools');
    }
};
