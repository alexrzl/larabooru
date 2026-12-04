<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Счётчик скачиваний поста (ADR-0025, волна 14).
 *
 * Растёт только на `GET /media/{path}?download=1` для выдаваемых версий
 * (`original`, `original_jpg`, `sample`): обычный inline-просмотр и превью
 * скачиванием не считаются. Отдельной таблицы-журнала нет — владелец выбрал
 * «одно число на пост» без привязки к пользователю.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedBigInteger('downloads_count')->default(0)->after('favorites_count');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('downloads_count');
        });
    }
};
