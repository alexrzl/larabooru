<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * comment_fragments — переводы комментариев (TZ_AI.md 2.5).
 * Хранит варианты текста комментария на разных языках.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comment_fragments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comment_id')->constrained('comments')->cascadeOnDelete();
            $table->string('source_lang', 16)->nullable();
            $table->string('target_lang', 16);
            $table->text('body');

            $table->index(['comment_id', 'target_lang']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_fragments');
    }
};
