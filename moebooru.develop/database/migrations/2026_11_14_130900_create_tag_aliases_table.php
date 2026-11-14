<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tag_aliases — алиасы тегов (TZ_AI.md 2.3, TZ_DEVELOPER.md 6.2).
 * `alias_id` — целевой тег (FK tags, cascade: алиас без цели не нужен).
 * Append-only: только created_at. Индекс по is_pending — очередь модерации.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('alias_id')->constrained('tags')->cascadeOnDelete();
            $table->boolean('is_pending')->default(true);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('is_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_aliases');
    }
};
