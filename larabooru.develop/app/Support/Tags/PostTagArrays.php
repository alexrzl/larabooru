<?php

namespace App\Support\Tags;

use App\Models\Post;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;

/**
 * Канонический `tags_array` / `tags_string` поста (ADR-0010, TZ_DEVELOPER.md 6.2).
 *
 * Единая точка пересчёта денормализованных полей из связи `post_tag`:
 * порядок — категория (`general → artist → copyright → character → meta`),
 * затем алфавит; `tags_string` — тот же порядок через один пробел.
 *
 * Используется джобами, которые меняют состав тегов массово (переименование,
 * применение алиаса/импликации) — без записи истории (историю пишет
 * `UpdatePostTagsAction` для пользовательских правок).
 *
 * `syncForTag()`/`syncForPosts()` — массовые варианты одним SQL (B3 ревью
 * 2026-12-12): переименование тега и смена категории должны сразу пересобрать
 * `tags_array` у всех постов тега, не дожидаясь async-джобы, иначе поиск по
 * новому имени временно пуст, а порядок в `tags_string` разъезжается.
 */
final class PostTagArrays
{
    /**
     * Пересчитывает `posts.tags_array`/`tags_string` из `post_tag`.
     *
     * @return list<string> канонический список имён
     */
    public static function sync(Post $post): array
    {
        $rows = DB::table('post_tag')
            ->join('tags', 'tags.id', '=', 'post_tag.tag_id')
            ->where('post_tag.post_id', $post->getKey())
            ->get(['tags.id', 'tags.name', 'tags.category']);

        $names = [];

        foreach ($rows as $row) {
            $names[] = [
                'name' => (string) $row->name,
                'category' => (string) $row->category,
            ];
        }

        usort($names, static fn (array $left, array $right): int => [
            Tag::CANONICAL_CATEGORY_ORDER[$left['category']] ?? 9,
            $left['name'],
        ] <=> [
            Tag::CANONICAL_CATEGORY_ORDER[$right['category']] ?? 9,
            $right['name'],
        ]);

        $list = array_map(static fn (array $tag): string => $tag['name'], $names);

        // B1 ревью 2026-12-12: `saveQuietly`, чтобы наблюдатель не пересчитывал
        // счётчики и не слал `PostTagsUpdated` внутри транзакции. Единственная
        // точка пересчёта/события — `UpdatePostTagsAction` (или массовая джоба).
        $post->forceFill([
            'tags_array' => $list,
            'tags_string' => implode(' ', $list),
        ])->saveQuietly();

        return $list;
    }

    /**
     * Пересчитывает поля у всех постов одного тега (переименование/категория).
     *
     * Один `UPDATE ... FROM` вместо N вызовов `sync()`: `tags_string` и
     * `tags_array` собираются с одинаковым `ORDER BY` в одном запросе, поэтому
     * разъехаться не могут. Триггер `posts_search_vector_trigger` пересоберёт
     * `search_vector` из нового `tags_string` сам.
     */
    public static function syncForTag(int $tagId): int
    {
        return self::syncWhere(
            'pt.post_id IN (SELECT pt2.post_id FROM post_tag pt2 WHERE pt2.tag_id = ?)',
            [$tagId],
        );
    }

    /**
     * Пересчитывает поля у конкретных постов (команда сверки, `--fix`).
     *
     * @param  list<int>  $postIds
     */
    public static function syncForPosts(array $postIds): int
    {
        if ($postIds === []) {
            return 0;
        }

        $ids = array_values(array_unique(array_map('intval', $postIds)));
        $literal = '{'.implode(',', $ids).'}';

        $updated = self::syncWhere('pt.post_id = ANY(?::bigint[])', [$literal]);

        // Посты без строк в `post_tag` не попадают в `FROM agg` — у них поля
        // нужно очистить отдельно (drift «в массиве есть теги, а связей нет»).
        $cleared = DB::update(
            "UPDATE posts SET tags_array = '{}', tags_string = ''"
            .' WHERE id = ANY(?::bigint[])'
            .' AND NOT EXISTS (SELECT 1 FROM post_tag pt WHERE pt.post_id = posts.id)',
            [$literal],
        );

        return $updated + $cleared;
    }

    /**
     * Общий строитель `UPDATE posts ... FROM (агрегат по post_tag)`.
     *
     * `CASE` повторяет `Tag::CANONICAL_CATEGORY_ORDER` (PHP-сортировку из
     * `Tag::sortCanonical`); при добавлении категории оба места нужно править.
     * `COLLATE "C"` в `ORDER BY` держит бинарный порядок байт, как PHP `<=>`
     * и `strcmp`, а не локаль БД (иначе `sync()` и SQL могли бы расходиться).
     *
     * @param  list<mixed>  $bindings
     */
    private static function syncWhere(string $postFilterSql, array $bindings): int
    {
        return (int) DB::update(
            <<<SQL
                UPDATE posts p
                SET
                    tags_array  = agg.tags_array,
                    tags_string = agg.tags_string
                FROM (
                    SELECT pt.post_id,
                           array_agg(t.name::text ORDER BY
                               CASE t.category
                                   WHEN 'general'   THEN 0
                                   WHEN 'artist'    THEN 1
                                   WHEN 'copyright' THEN 2
                                   WHEN 'character' THEN 3
                                   WHEN 'meta'      THEN 4
                                   ELSE 9 END,
                               t.name COLLATE "C"
                           ) AS tags_array,
                           coalesce(string_agg(t.name::text, ' ' ORDER BY
                               CASE t.category
                                   WHEN 'general'   THEN 0
                                   WHEN 'artist'    THEN 1
                                   WHEN 'copyright' THEN 2
                                   WHEN 'character' THEN 3
                                   WHEN 'meta'      THEN 4
                                   ELSE 9 END,
                               t.name COLLATE "C"
                           ), '') AS tags_string
                    FROM post_tag pt
                    JOIN tags t ON t.id = pt.tag_id
                    WHERE {$postFilterSql}
                    GROUP BY pt.post_id
                ) agg
                WHERE p.id = agg.post_id
                SQL,
            $bindings,
        );
    }
}
