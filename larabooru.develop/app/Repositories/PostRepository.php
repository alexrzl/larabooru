<?php

namespace App\Repositories;

use App\Models\Post;
use Illuminate\Support\Facades\Cache;

/**
 * Кэширующий репозиторий постов (TZ_DEVELOPER.md 4.4, Фаза 4).
 *
 * Ключи кэша: `post:{id}` (модель), `post:{id}:counters` (счётчики — короткий TTL).
 * Laravel-«теги кэша» не используются: они поддерживаются только redis/memcached,
 * а локально `CACHE_STORE=database`.
 */
final class PostRepository
{
    /** TTL кэша поста (секунды) — 1 час. */
    public const TTL_POST = 3600;

    /** TTL кэша счётчиков (секунды) — 5 минут. */
    public const TTL_COUNTERS = 300;

    public function findCached(int $id): ?Post
    {
        /** @var Post|null $post */
        $post = Cache::remember(
            $this->cacheKey($id),
            self::TTL_POST,
            fn (): ?Post => Post::query()->with('files')->find($id),
        );

        return $post;
    }

    public function findCachedByUlid(string $ulid): ?Post
    {
        $id = Post::query()->where('ulid', $ulid)->value('id');

        return is_numeric($id) ? $this->findCached((int) $id) : null;
    }

    /**
     * Счётчики поста с коротким TTL (`score`, `favorites_count`, `tags_string`).
     *
     * @return array{score: int, favorites_count: int, tags_string: string|null}|null
     */
    public function countersCached(int $id): ?array
    {
        /** @var array{score: int, favorites_count: int, tags_string: string|null}|null $counters */
        $counters = Cache::remember(
            $this->countersKey($id),
            self::TTL_COUNTERS,
            function () use ($id): ?array {
                $post = Post::query()->find($id);

                if ($post === null) {
                    return null;
                }

                return [
                    'score' => (int) $post->score,
                    'favorites_count' => (int) $post->favorites_count,
                    'tags_string' => $post->tags_string,
                ];
            },
        );

        return $counters;
    }

    public function invalidateCache(Post|int $post): void
    {
        $id = $post instanceof Post ? (int) $post->id : $post;

        Cache::forget($this->cacheKey($id));
        Cache::forget($this->countersKey($id));
    }

    /**
     * Сброс кэша пачки постов (тихие массовые операции с тегами).
     *
     * @param  list<int>  $postIds
     */
    public function invalidateCacheForMany(array $postIds): void
    {
        foreach ($postIds as $postId) {
            $this->invalidateCache($postId);
        }
    }

    public function invalidateCounters(Post|int $post): void
    {
        $id = $post instanceof Post ? (int) $post->id : $post;

        Cache::forget($this->countersKey($id));
    }

    public function cacheKey(int $postId): string
    {
        return "post:{$postId}";
    }

    public function countersKey(int $postId): string
    {
        return "post:{$postId}:counters";
    }
}
