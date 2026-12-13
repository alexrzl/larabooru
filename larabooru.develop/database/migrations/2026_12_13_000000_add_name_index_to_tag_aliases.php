<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Индекс под разворот алиасов в поиске (B4 ревью 2026-12-12).
 *
 * `TagResolverService::resolve()` на каждом имени тега делает
 * `tag_aliases WHERE name = ? AND is_pending = false`; до подключения резолвера
 * к поиску (`PostSearchService`) это был редкий путь, теперь — горячий.
 * Частичный btree-индекс закрывает именно этот запрос.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX IF NOT EXISTS tag_aliases_name_pending_index ON tag_aliases (name) WHERE is_pending = false');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tag_aliases_name_pending_index');
    }
};
