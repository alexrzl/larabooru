<?php

namespace App\Services\Tags;

use App\Models\Tag;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Кэш связанных тегов (TZ_DEVELOPER.md 4.2, Фаза 4).
 *
 * `compute()` считает top-N тегов, встречающихся вместе с заданным (JOIN `post_tag`
 * + `GROUP BY`/`HAVING COUNT`); результат кладётся в `tags.cached_related` (jsonb)
 * с отметкой `cached_related_expires_at`, а также в кэш-стор ключом `tag:{id}:related`.
 */
final class RelatedTagsService
{
    /** TTL кэша связанных тегов (кэш-стор), секунды. */
    public const TTL = 3600;

    /** Срок жизни значения в `tags.cached_related_expires_at`, часы. */
    public const COLUMN_TTL_HOURS = 24;

    public const LIMIT = 20;

    /**
     * Top-N тегов, встречающихся вместе с заданным.
     *
     * @return list<array{id: int, name: string, category: string, count: int}>
     */
    public function compute(Tag $tag, int $limit = self::LIMIT): array
    {
        /** @var list<object{id: int|string, name: string, category: string, shared: int|string}> $rows */
        $rows = DB::select(
            <<<'SQL'
                select t.id, t.name, t.category, count(*) as shared
                from post_tag source
                join posts p on p.id = source.post_id
                    and p.deleted_at is null
                    and p.status = 'active'
                join post_tag other on other.post_id = source.post_id
                    and other.tag_id <> source.tag_id
                join tags t on t.id = other.tag_id
                where source.tag_id = ?
                group by t.id, t.name, t.category
                order by shared desc, t.post_count desc, t.name asc
                limit ?
                SQL,
            [$tag->id, $limit],
        );

        return array_map(
            static fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'category' => (string) $row->category,
                'count' => (int) $row->shared,
            ],
            $rows,
        );
    }

    /**
     * Связанные теги с учётом кэша: свежие `cached_related` → из БД, иначе пересчёт.
     *
     * @return list<array{id: int, name: string, category: string, count: int}>
     */
    public function related(Tag $tag, bool $forceRefresh = false): array
    {
        if (! $forceRefresh && $this->isFresh($tag)) {
            return $this->fromColumn($tag);
        }

        return $this->refresh($tag);
    }

    /**
     * Пересчитать и записать в `tags.cached_related` + `cached_related_expires_at`.
     *
     * @return list<array{id: int, name: string, category: string, count: int}>
     */
    public function refresh(Tag $tag, int $limit = self::LIMIT): array
    {
        $related = $this->compute($tag, $limit);

        $tag->forceFill([
            'cached_related' => $related,
            'cached_related_expires_at' => now()->addHours(self::COLUMN_TTL_HOURS),
        ])->save();

        Cache::put($this->cacheKey((int) $tag->id), $related, self::TTL);

        return $related;
    }

    /**
     * Значение из кэш-стора (или из колонки, если в сторе нет).
     *
     * @return list<array{id: int, name: string, category: string, count: int}>
     */
    public function cached(Tag $tag): array
    {
        /** @var list<array{id: int, name: string, category: string, count: int}> $value */
        $value = Cache::remember(
            $this->cacheKey((int) $tag->id),
            self::TTL,
            fn (): array => $this->fromColumn($tag),
        );

        return $value;
    }

    public function isFresh(Tag $tag): bool
    {
        return $tag->cached_related !== null
            && $tag->cached_related_expires_at !== null
            && $tag->cached_related_expires_at->isFuture();
    }

    /**
     * Сброс кэша тега: колонки обнуляются, ключ удаляется.
     */
    public function invalidate(Tag|int $tag): void
    {
        $id = $tag instanceof Tag ? (int) $tag->id : $tag;

        DB::table('tags')->where('id', $id)->update([
            'cached_related' => null,
            'cached_related_expires_at' => null,
        ]);

        Cache::forget($this->cacheKey($id));

        if ($tag instanceof Tag) {
            $tag->forceFill(['cached_related' => null, 'cached_related_expires_at' => null]);
        }
    }

    /**
     * Сброс кэша для тегов поста (слушатель `PostTagsUpdated`, а также
     * массовые джобы/действия, которые обновляют кэш напрямую).
     *
     * @param  list<string>  $names
     * @return list<int> идентификаторы затронутых тегов
     */
    public function invalidateByNames(array $names): array
    {
        if ($names === []) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = Tag::query()->whereIn('name', $names)->pluck('id')->all();

        foreach ($ids as $id) {
            $this->invalidate($id);
        }

        return $ids;
    }

    public function cacheKey(int $tagId): string
    {
        return "tag:{$tagId}:related";
    }

    /**
     * @return list<array{id: int, name: string, category: string, count: int}>
     */
    private function fromColumn(Tag $tag): array
    {
        $value = $tag->cached_related;

        if (! is_array($value)) {
            return [];
        }

        /** @var list<array{id: int, name: string, category: string, count: int}> $value */
        return $value;
    }
}
