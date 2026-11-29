<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * B6 (волна 4): индексы под сортировки ленты и под фильтр видимости.
 *
 * До этого `sort=score` и `sort=favorites` сортировали по неиндексированным
 * колонкам, а лента `where visibility/status order by created_at` опиралась на
 * два отдельных индекса и сортировала результат. На 100k постов это full scan
 * + sort.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Сортировка «Лучшее» и API `?sort=score` (tie-breaker по id — ADR-0009).
        DB::statement('CREATE INDEX IF NOT EXISTS posts_score_id_index ON posts (score DESC, id DESC)');

        // Сортировка «Избранное».
        DB::statement('CREATE INDEX IF NOT EXISTS posts_favorites_count_id_index ON posts (favorites_count DESC, id DESC)');

        // Лента: публичные активные посты в порядке создания (пагинация и соседи).
        DB::statement('CREATE INDEX IF NOT EXISTS posts_visibility_status_created_at_id_index ON posts (visibility, status, created_at DESC, id DESC)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS posts_visibility_status_created_at_id_index');
        DB::statement('DROP INDEX IF EXISTS posts_favorites_count_id_index');
        DB::statement('DROP INDEX IF EXISTS posts_score_id_index');
    }
};
