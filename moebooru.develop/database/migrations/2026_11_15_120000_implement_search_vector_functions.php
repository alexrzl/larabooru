<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ФАЗА 4.1 — реальные тела функций `update_*_search_vector()` (TZ_DEVELOPER.md 4.4).
 *
 * В AI-Фазе 2 функции были созданы заглушками (`RETURN NEW`), здесь заполняются
 * веса и словари:
 *   - `simple` — теги и латиница (`posts.tags_string`, `posts.source`, `tags.name`);
 *   - `russian` — русскоязычные тексты (`comments`, `forum_*`, `pools`, `notes`).
 *
 * Триггеры `*_search_vector_trigger` (BEFORE INSERT OR UPDATE) уже созданы в
 * миграции `2026_11_14_150800_create_search_vector_triggers.php` — тела функций
 * подменяются через `CREATE OR REPLACE FUNCTION`, пересоздавать триггеры не нужно.
 *
 * Здесь же включается `pg_trgm` (нечёткий поиск тегов, TZ 4.1) и GIN trgm-индекс
 * на `tags.name` для оператора `%`.
 */
return new class extends Migration
{
    /**
     * Тело функции: таблица => SQL-выражение для `search_vector`.
     *
     * @var array<string, string>
     */
    private const BODIES = [
        'update_post_search_vector' => <<<'SQL'
            setweight(to_tsvector('simple', coalesce(NEW.tags_string, '')), 'A') ||
            setweight(to_tsvector('simple', coalesce(NEW.source, '')), 'B')
        SQL,
        'update_comment_search_vector' => <<<'SQL'
            setweight(to_tsvector('russian', coalesce(NEW.body, '')), 'A')
        SQL,
        'update_forum_topic_search_vector' => <<<'SQL'
            setweight(to_tsvector('russian', coalesce(NEW.title, '')), 'A')
        SQL,
        'update_forum_post_search_vector' => <<<'SQL'
            setweight(to_tsvector('russian', coalesce(NEW.body, '')), 'A')
        SQL,
        'update_pool_search_vector' => <<<'SQL'
            setweight(to_tsvector('russian', coalesce(NEW.name, '')), 'A') ||
            setweight(to_tsvector('russian', coalesce(NEW.description, '')), 'B')
        SQL,
        'update_note_search_vector' => <<<'SQL'
            setweight(to_tsvector('russian', coalesce(NEW.body, '')), 'A')
        SQL,
        'update_tag_search_vector' => <<<'SQL'
            setweight(to_tsvector('simple', coalesce(NEW.name, '')), 'A') ||
            setweight(to_tsvector('simple', coalesce(NEW.slug, '')), 'B')
        SQL,
    ];

    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        foreach (self::BODIES as $function => $expression) {
            DB::statement($this->createFunction($function, $expression));
        }

        DB::statement('CREATE INDEX IF NOT EXISTS tags_name_trgm_gin ON tags USING gin (name gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tags_name_trgm_gin');

        // Возврат к заглушкам AI-Фазы 2 (`RETURN NEW`), триггеры остаются.
        foreach (array_keys(self::BODIES) as $function) {
            DB::statement($this->createFunction($function, 'NULL'));
        }
    }

    private function createFunction(string $function, string $expression): string
    {
        return <<<SQL
            CREATE OR REPLACE FUNCTION {$function}() RETURNS trigger AS $$
            BEGIN
                NEW.search_vector := {$expression};
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
            SQL;
    }
};
