<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Заготовки функций и триггеров для `search_vector` (TZ_AI.md 2.13, TZ_DEVELOPER.md 4.4).
 *
 * AI создаёт только каркас: функции возвращают NEW без изменения `search_vector`,
 * логику (`to_tsvector`, веса A/B, источники полей) пишет разработчик на Фазе 4.
 * Все триггеры — BEFORE INSERT OR UPDATE.
 */
return new class extends Migration
{
    /**
     * Функция → таблица, на которой висит триггер.
     *
     * @var array<string, string>
     */
    private const TRIGGERS = [
        'update_post_search_vector' => 'posts',
        'update_comment_search_vector' => 'comments',
        'update_forum_topic_search_vector' => 'forum_topics',
        'update_forum_post_search_vector' => 'forum_posts',
        'update_tag_search_vector' => 'tags',
        'update_pool_search_vector' => 'pools',
        'update_note_search_vector' => 'notes',
    ];

    public function up(): void
    {
        foreach (array_keys(self::TRIGGERS) as $function) {
            DB::statement(implode("\n", [
                'CREATE OR REPLACE FUNCTION '.$function.'() RETURNS trigger AS $$',
                'BEGIN',
                '    -- TODO: реализация разработчиком (TZ_DEVELOPER.md 4.4, Фаза 4):',
                '    --   NEW.search_vector := to_tsvector(...);',
                '    RETURN NEW;',
                'END;',
                '$$ LANGUAGE plpgsql;',
            ]));
        }

        foreach (self::TRIGGERS as $function => $table) {
            DB::statement(sprintf(
                'CREATE TRIGGER %s_search_vector_trigger BEFORE INSERT OR UPDATE ON %s FOR EACH ROW EXECUTE FUNCTION %s()',
                $table,
                $table,
                $function,
            ));
        }
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $function => $table) {
            DB::statement(sprintf('DROP TRIGGER IF EXISTS %s_search_vector_trigger ON %s', $table, $table));
        }

        foreach (array_keys(self::TRIGGERS) as $function) {
            DB::statement('DROP FUNCTION IF EXISTS '.$function.'()');
        }
    }
};
