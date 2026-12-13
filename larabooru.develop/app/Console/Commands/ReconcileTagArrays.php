<?php

namespace App\Console\Commands;

use App\Jobs\RecomputeRelatedTagsJob;
use App\Repositories\PostRepository;
use App\Services\Tags\RelatedTagsService;
use App\Support\Tags\PostTagArrays;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Сверка `posts.tags_array`/`tags_string` с источником истины `post_tag`
 * (B3 ревью 2026-12-12).
 *
 * Денормализация обновляется асинхронно (джобы, массовые операции), и упавшая
 * джоба оставляла расхождение навсегда: ночная `RecomputeAllCountersJob` чинит
 * только счётчики. Команда находит посты, у которых канонический набор имён из
 * `post_tag` не совпадает с `tags_array`/`tags_string`, и по флагу `--fix`
 * пересобирает оба поля одним SQL. По умолчанию — только отчёт (dry-run).
 *
 * Exit-код: `1`, если расхождения найдены без `--fix` (сигнал мониторингу);
 * иначе `0`.
 */
final class ReconcileTagArrays extends Command
{
    protected $signature = 'tags:reconcile-arrays
                            {--fix : Починить расхождения (без флага — только отчёт)}
                            {--chunk=1000 : Постов в батче}
                            {--limit=0 : Максимум найденных расхождений (0 — без лимита)}';

    protected $description = 'Сверить posts.tags_array/tags_string с post_tag и починить расхождения';

    public function handle(PostRepository $posts, RelatedTagsService $related): int
    {
        $fix = (bool) $this->option('fix');
        $chunk = max(1, (int) $this->option('chunk'));
        $limit = max(0, (int) $this->option('limit'));

        $cursor = 0;
        $found = 0;
        $fixed = 0;

        $this->info(($fix ? 'Починка' : 'Отчёт').' расхождений tags_array ↔ post_tag'.($limit > 0 ? " (лимит {$limit})" : '').'.');

        while (true) {
            $remaining = $limit > 0 ? $limit - $found : null;

            if ($remaining !== null && $remaining <= 0) {
                break;
            }

            $rows = $this->mismatched($cursor, $chunk, $remaining);

            if ($rows === []) {
                break;
            }

            $found += count($rows);

            if ($fix) {
                $fixed += $this->repair($rows, $posts, $related);
            }

            $cursor = (int) end($rows)->id;

            if (count($rows) < $chunk || ($limit > 0 && $found >= $limit)) {
                break;
            }
        }

        if ($found === 0) {
            $this->info('Расхождений нет.');

            return self::SUCCESS;
        }

        if ($fix) {
            $this->info("Найдено расхождений: {$found}, починено постов: {$fixed}.");

            return self::SUCCESS;
        }

        $this->warn("Найдено расхождений: {$found}. Запустите с --fix для починки.");

        return self::FAILURE;
    }

    /**
     * Посты, у которых канонический набор из `post_tag` не совпадает с полями.
     *
     * @return list<object{id: int|string, old_array: string|null, canonical_array: string|null}>
     */
    private function mismatched(int $cursor, int $chunk, ?int $remaining): array
    {
        $limit = $remaining === null ? $chunk : max(1, min($chunk, $remaining));

        /** @var list<object{id: int|string, old_array: string|null, canonical_array: string|null}> $rows */
        $rows = DB::select(
            <<<'SQL'
                SELECT p.id, p.tags_array::text AS old_array, agg.canonical_array::text AS canonical_array
                FROM posts p
                JOIN LATERAL (
                    SELECT coalesce(array_agg(t.name::text ORDER BY
                               CASE t.category
                                   WHEN 'general'   THEN 0
                                   WHEN 'artist'    THEN 1
                                   WHEN 'copyright' THEN 2
                                   WHEN 'character' THEN 3
                                   WHEN 'meta'      THEN 4
                                   ELSE 9 END,
                               t.name COLLATE "C"
                           ), ARRAY[]::text[]) AS canonical_array,
                           coalesce(string_agg(t.name::text, ' ' ORDER BY
                               CASE t.category
                                   WHEN 'general'   THEN 0
                                   WHEN 'artist'    THEN 1
                                   WHEN 'copyright' THEN 2
                                   WHEN 'character' THEN 3
                                   WHEN 'meta'      THEN 4
                                   ELSE 9 END,
                               t.name COLLATE "C"
                           ), '') AS canonical_string
                    FROM post_tag pt
                    JOIN tags t ON t.id = pt.tag_id
                    WHERE pt.post_id = p.id
                ) agg ON true
                WHERE p.id > ?
                  AND (p.tags_array IS DISTINCT FROM agg.canonical_array
                    OR p.tags_string IS DISTINCT FROM agg.canonical_string)
                ORDER BY p.id
                LIMIT ?
                SQL,
            [$cursor, $limit],
        );

        return $rows;
    }

    /**
     * Пересобирает поля найденных постов и сбрасывает зависящий кэш.
     *
     * @param  list<object{id: int|string, old_array: string|null, canonical_array: string|null}>  $rows
     */
    private function repair(array $rows, PostRepository $posts, RelatedTagsService $related): int
    {
        $postIds = [];
        $names = [];

        foreach ($rows as $row) {
            $postIds[] = (int) $row->id;

            foreach ([$this->parsePgArray($row->old_array), $this->parsePgArray($row->canonical_array)] as $list) {
                foreach ($list as $name) {
                    $names[$name] = true;
                }
            }
        }

        $fixed = PostTagArrays::syncForPosts($postIds);
        $posts->invalidateCacheForMany($postIds);

        $tagIds = $related->invalidateByNames(array_keys($names));

        if ($tagIds !== []) {
            RecomputeRelatedTagsJob::dispatch($tagIds);
        }

        $this->line('  починено постов: '.count($postIds));

        Log::info('tags:reconcile-arrays: repaired posts', [
            'count' => count($postIds),
            'post_ids' => array_slice($postIds, 0, 20),
        ]);

        return $fixed;
    }

    /**
     * PostgreSQL `text[]`-литерал → список имён (`{}` → []).
     *
     * @return list<string>
     */
    private function parsePgArray(?string $value): array
    {
        $trimmed = trim((string) $value, '{}');

        if ($trimmed === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (string $item): string => trim(trim($item), '"'),
            explode(',', $trimmed),
        ), static fn (string $item): bool => $item !== ''));
    }
}
