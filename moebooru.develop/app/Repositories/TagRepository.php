<?php

namespace App\Repositories;

use App\Models\Tag;
use App\Services\Tags\RelatedTagsService;
use Illuminate\Support\Facades\Cache;

/**
 * Кэширующий репозиторий тегов (TZ_DEVELOPER.md 4.4, Фаза 4).
 *
 * Ключи: `tag:{id}` (модель, TTL 1 час), `tag:{id}:related` (связанные теги —
 * ведёт `RelatedTagsService`).
 */
final class TagRepository
{
    /** TTL кэша тега (секунды) — 1 час. */
    public const TTL_TAG = 3600;

    public function __construct(private readonly RelatedTagsService $relatedTags) {}

    public function findCached(int $id): ?Tag
    {
        /** @var Tag|null $tag */
        $tag = Cache::remember(
            $this->cacheKey($id),
            self::TTL_TAG,
            fn (): ?Tag => Tag::query()->find($id),
        );

        return $tag;
    }

    public function findCachedByName(string $name): ?Tag
    {
        $id = Tag::query()->where('name', $name)->value('id');

        return is_numeric($id) ? $this->findCached((int) $id) : null;
    }

    /**
     * Связанные теги с учётом кэша (`RelatedTagsService::related()`).
     *
     * @return list<array{id: int, name: string, category: string, count: int}>
     */
    public function related(Tag $tag, bool $forceRefresh = false): array
    {
        return $this->relatedTags->related($tag, $forceRefresh);
    }

    public function invalidateCache(Tag|int $tag): void
    {
        $id = $tag instanceof Tag ? (int) $tag->id : $tag;

        Cache::forget($this->cacheKey($id));
        $this->relatedTags->invalidate($id);
    }

    public function cacheKey(int $tagId): string
    {
        return "tag:{$tagId}";
    }
}
