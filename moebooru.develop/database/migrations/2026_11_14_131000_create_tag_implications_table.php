<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tag_implications — импликации тегов «если A, то B» (TZ_AI.md 2.3, TZ_DEVELOPER.md 6.2).
 * predicate_id → consequent_id, обе ссылки на tags (cascade).
 * Append-only: только created_at. Индекс по is_pending — очередь модерации.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_implications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predicate_id')->constrained('tags')->cascadeOnDelete();
            $table->foreignId('consequent_id')->constrained('tags')->cascadeOnDelete();
            $table->boolean('is_pending')->default(true);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('is_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_implications');
    }
};
