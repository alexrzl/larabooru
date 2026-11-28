<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Одна нерассмотренная жалоба на пост от одного пользователя (B20, батч 1.4).
 *
 * Проверка «уже жаловался» в `FlagPostAction` была неатомарной, поэтому один
 * аккаунт мог создать несколько нерассмотренных жалоб на один пост (параллельные
 * запросы проходили предварительную проверку до вставки). Сначала чистим уже
 * накопившиеся дубли, затем закрываем гонку частично-уникальным индексом.
 *
 * Дубли: для каждой пары `(post_id, user_id)` среди `is_resolved = false`
 * остаётся жалоба с минимальным `id` (самая ранняя), остальные удаляются.
 * Жалобы с `user_id = NULL` (пользователь удалён, `nullOnDelete`) не трогаем:
 * `NULL` не равен `NULL`, и уникальный индекс такие строки не конфликтуют.
 *
 * Таблица append-only (`created_at`, без `deleted_at`/soft deletes), поэтому
 * условие ограничивается `is_resolved`.
 *
 * Откат возвращает только индекс: удалённые дубли не восстанавливаются
 * (осознанно — это и есть цель миграции).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            DELETE FROM flagged_post_details a
            USING flagged_post_details b
            WHERE a.id > b.id
              AND a.post_id = b.post_id
              AND a.user_id = b.user_id
              AND a.is_resolved = false
              AND b.is_resolved = false
        SQL);

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX flagged_post_details_post_user_unresolved_unique
                ON flagged_post_details (post_id, user_id)
                WHERE is_resolved = false
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS flagged_post_details_post_user_unresolved_unique');
    }
};
