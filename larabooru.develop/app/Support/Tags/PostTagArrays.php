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
}
