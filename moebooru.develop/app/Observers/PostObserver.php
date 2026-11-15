<?php

namespace App\Observers;

use App\Models\Post;
use App\Models\Tag;
use App\Services\Counters\CountersService;

/**
 * Счётчики тегов при изменении поста (TZ_DEVELOPER.md 4.3, Фаза 4).
 *
 * Реагирует на `created`/`updated`/`deleted`/`restored`: пересчитывает
 * `post_count` и `safe_post_count` затронутых тегов (текущий `tags_array`
 * плюс прежний — на случай смены набора тегов).
 */
final class PostObserver
{
    public function __construct(private readonly CountersService $counters) {}

    public function created(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post));
    }

    public function updated(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
    }

    public function deleted(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
    }

    public function forceDeleted(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
    }

    public function restored(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post));
    }

    /**
     * Идентификаторы тегов из `tags_array` (при `withOriginal` — вместе с прежними).
     *
     * @return list<int>
     */
    private function affectedTagIds(Post $post, bool $withOriginal = false): array
    {
        $names = (array) ($post->tags_array ?? []);

        if ($withOriginal) {
            $names = array_merge($names, (array) ($post->getOriginal('tags_array') ?? []));
        }

        $names = array_values(array_unique(array_filter(
            array_map(static fn (mixed $name): string => (string) $name, $names),
            static fn (string $name): bool => $name !== '',
        )));

        if ($names === []) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = Tag::query()->whereIn('name', $names)->pluck('id')->all();

        return $ids;
    }
}
