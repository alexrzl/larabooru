<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Волна 26: частичный индекс под порядок «родитель первым» (`Pool::posts()`).
 *
 * `Pool::posts()` сортирует по `exists (... children.parent_id = posts.id and
 * children.deleted_at is null)`. Обычный `posts_parent_id_index` не покрывает
 * условие `deleted_at is null`; partial index меньше и точнее под этот запрос.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(
            'CREATE INDEX IF NOT EXISTS posts_parent_id_live_index ON posts (parent_id) WHERE deleted_at IS NULL',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS posts_parent_id_live_index');
    }
};
