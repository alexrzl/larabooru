<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Цвета групп тегов (категорий): general/artist/copyright/character/meta.
 *
 * Цвет назначается не отдельному тегу, а группе — так он одинаков для всех
 * тегов категории и в списках, и на странице поста.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_category_colors', function (Blueprint $table) {
            $table->string('category', 32)->primary();
            $table->char('color', 7);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_category_colors');
    }
};
