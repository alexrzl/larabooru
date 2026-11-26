<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * artist_urls — ссылки художника (TZ_AI.md 2.4).
 * `normalized_url` заполняет UrlNormalizerService (Фаза 6) и по нему идёт поиск/дедуп.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('artist_urls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('artist_id')->constrained('artists')->cascadeOnDelete();
            $table->text('url');
            $table->string('normalized_url')->nullable();

            $table->index('normalized_url');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('artist_urls');
    }
};
