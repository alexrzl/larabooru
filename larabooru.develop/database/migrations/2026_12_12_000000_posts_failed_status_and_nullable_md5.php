<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Освобождение MD5 у сбойной обработки (A2 ревью 2026-12-12, ADR-0026).
 *
 * Раньше после исчерпания ретраев пост навсегда оставался `pending`+`unlisted`
 * и занимал уникальный индекс `posts.md5`: повторно загрузить тот же файл было
 * нельзя («дубликат»), а убрать пост мог только стафф.
 *
 * - `md5` становится nullable: `NULL` = «хэш освобождён». Unique-индекс
 *   Postgres пропускает несколько `NULL`, поэтому слот можно переиспользовать;
 * - в CHECK статуса добавляется `failed` — явный статус сбойной обработки
 *   (автор видит пост по ULID, в ленту он не попадает).
 *
 * В `down()` освобождённые md5 заполняются уникальным плейсхолдером от ULID,
 * иначе `NOT NULL` восстановить нельзя, не потеряв строки.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->char('md5', 32)->nullable()->change();
        });

        DB::statement('ALTER TABLE posts DROP CONSTRAINT posts_status_check');
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_status_check CHECK (status IN ('pending','active','flagged','deleted','failed'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE posts SET status = 'deleted' WHERE status = 'failed'");

        // NULL-ов в md5 может быть много, а уникальный индекс не допустит
        // одинаковых плейсхолдеров — берём 32 символа md5 от уникального ULID.
        DB::statement('UPDATE posts SET md5 = substr(md5(ulid), 1, 32) WHERE md5 IS NULL');

        DB::statement('ALTER TABLE posts DROP CONSTRAINT posts_status_check');
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_status_check CHECK (status IN ('pending','active','flagged','deleted'))");

        Schema::table('posts', function (Blueprint $table): void {
            $table->char('md5', 32)->nullable(false)->change();
        });
    }
};
