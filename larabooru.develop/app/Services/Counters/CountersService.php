<?php

namespace App\Services\Counters;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Пересчёт денормализованных счётчиков (TZ_DEVELOPER.md 4.3, Фаза 4).
 *
 * Счётчики считаются агрегатным SQL (не в PHP): наблюдатели вызывают методы для
 * затронутых строк, ночной `RecomputeAllCountersJob` — для всех.
 *
 * Семантика:
 * - `tags.post_count` — неудалённые посты со статусом `active`;
 * - `tags.safe_post_count` — из них с рейтингом `safe`;
 * - `pools.post_count` — неудалённые посты в пуле;
 * - `posts.score` — сумма `post_votes.score`, `posts.favorites_count` — число избранного.
 */
final class CountersService
{
    /**
     * @param  list<int>|null  $tagIds  `null` — пересчитать все теги
     */
    public function recomputeTags(?array $tagIds = null): int
    {
        if ($tagIds !== null) {
            // A3 ревью 2026-12-12: пустой список — не «пересчитать всё», а
            // ничего не делать (иначе каждый save без тегов гонял пустой UPDATE).
            $tagIds = array_values(array_unique($tagIds));
            sort($tagIds);

            if ($tagIds === []) {
                return 0;
            }
        }

        return DB::table('tags')
            ->when($tagIds !== null, fn (Builder $query): Builder => $query->whereIn('id', $tagIds))
            ->update([
                'post_count' => DB::raw(
                    '(select count(*) from post_tag pt'
                    .' join posts p on p.id = pt.post_id'
                    ." where pt.tag_id = tags.id and p.deleted_at is null and p.status = 'active')",
                ),
                'safe_post_count' => DB::raw(
                    '(select count(*) from post_tag pt'
                    .' join posts p on p.id = pt.post_id'
                    ." where pt.tag_id = tags.id and p.deleted_at is null and p.status = 'active' and p.rating = 'safe')",
                ),
            ]);
    }

    /**
     * @param  list<int>|null  $poolIds  `null` — пересчитать все пулы
     */
    public function recomputePools(?array $poolIds = null): int
    {
        return DB::table('pools')
            ->when($poolIds !== null, fn (Builder $query): Builder => $query->whereIn('id', $poolIds))
            ->update([
                'post_count' => DB::raw(
                    '(select count(*) from pool_post pp'
                    .' join posts p on p.id = pp.post_id'
                    .' where pp.pool_id = pools.id and p.deleted_at is null)',
                ),
            ]);
    }

    /**
     * @param  list<int>|null  $postIds  `null` — пересчитать все посты
     */
    public function recomputePosts(?array $postIds = null): int
    {
        return DB::table('posts')
            ->when($postIds !== null, fn (Builder $query): Builder => $query->whereIn('id', $postIds))
            ->update([
                'score' => DB::raw('(select coalesce(sum(pv.score), 0) from post_votes pv where pv.post_id = posts.id)'),
                'favorites_count' => DB::raw('(select count(*) from favorites f where f.post_id = posts.id)'),
            ]);
    }

    /**
     * Полный пересчёт (ночной job, приёмка фазы).
     */
    public function recomputeAll(): void
    {
        $this->recomputeTags();
        $this->recomputePools();
        $this->recomputePosts();
    }
}
