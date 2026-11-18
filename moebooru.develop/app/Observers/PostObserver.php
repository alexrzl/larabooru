<?php

namespace App\Observers;

use App\Events\PostStatusChanged;
use App\Events\PostTagsUpdated;
use App\Models\Post;
use App\Models\Tag;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;

/**
 * Счётчики тегов и кэш поста при изменении поста (TZ_DEVELOPER.md 4.2–4.4, Фаза 4).
 *
 * Реагирует на `created`/`updated`/`deleted`/`restored`:
 * - пересчитывает `post_count` и `safe_post_count` затронутых тегов (текущий
 *   `tags_array` плюс прежний — на случай смены набора тегов);
 * - сбрасывает кэш поста (`PostRepository`);
 * - при смене набора тегов отправляет `PostTagsUpdated` (сброс кэша связанных
 *   тегов). В обычном потоке это событие отправляет `UpdatePostTagsAction` (Фаза 6).
 */
final class PostObserver
{
    public function __construct(
        private readonly CountersService $counters,
        private readonly PostRepository $posts,
    ) {}

    public function created(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post));
    }

    public function updated(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
        $this->posts->invalidateCache($post);

        $previous = $this->tagNames($post->getOriginal('tags_array'));
        $current = $this->tagNames($post->tags_array);

        if ($previous !== $current) {
            PostTagsUpdated::dispatch($post, $current, $previous);
        }

        // Смена статуса — real-time для зрителей поста (TZ_DEVELOPER.md 6, ADR-0021).
        if ($post->getOriginal('status') !== $post->status) {
            PostStatusChanged::dispatch($post);
        }
    }

    public function deleted(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
        $this->posts->invalidateCache($post);
    }

    public function forceDeleted(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
        $this->posts->invalidateCache($post);
    }

    public function restored(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post));
        $this->posts->invalidateCache($post);
    }

    /**
     * Идентификаторы тегов из `tags_array` (при `withOriginal` — вместе с прежними).
     *
     * @return list<int>
     */
    private function affectedTagIds(Post $post, bool $withOriginal = false): array
    {
        $names = $this->tagNames($post->tags_array);

        if ($withOriginal) {
            $names = array_values(array_unique(array_merge($names, $this->tagNames($post->getOriginal('tags_array')))));
        }

        if ($names === []) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = Tag::query()->whereIn('name', $names)->pluck('id')->all();

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function tagNames(mixed $tags): array
    {
        if (! is_array($tags)) {
            return [];
        }

        $names = array_map(static fn (mixed $name): string => (string) $name, $tags);
        $names = array_filter($names, static fn (string $name): bool => $name !== '');

        return array_values(array_unique($names));
    }
}
