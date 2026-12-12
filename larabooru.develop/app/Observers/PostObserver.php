<?php

namespace App\Observers;

use App\Events\PostStatusChanged;
use App\Events\PostTagsUpdated;
use App\Models\Post;
use App\Models\Tag;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;
use App\Support\Database\AfterCommit;

/**
 * Счётчики тегов и кэш поста при изменении поста (TZ_DEVELOPER.md 4.2–4.4, Фаза 4).
 *
 * Реагирует на `created`/`updated`/`deleted`/`restored`:
 * - пересчитывает `post_count` и `safe_post_count` затронутых тегов — **только
 *   когда меняется поле, влияющее на счётчик** (`tags_array`, `status`, `rating`,
 *   `deleted_at`; A3 ревью 2026-12-12). Сохранение ширины/размера/md5/кадров/
 *   скачиваний тяжёлый `COUNT(*)` не запускает;
 * - сбрасывает кэш поста (`PostRepository`);
 * - `PostStatusChanged` при смене статуса.
 *
 * `PostTagsUpdated` на штатной правке тегов шлёт `UpdatePostTagsAction` (B1
 * ревью 2026-12-12): `PostTagArrays` сохраняет пост «тихо», поэтому здесь
 * события нет. Observer отправляет его только при прямой записи `tags_array`
 * в обход Action — чтобы не оставлять протухшим кэш связанных тегов.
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
        // `deleted_at` в гейт не входит: soft delete и restore пересчитывают
        // счётчики через события `deleted`/`restored`. Иначе `restore()`
        // (save + restored) считал бы один и тот же набор дважды.
        if ($post->wasChanged(['tags_array', 'status', 'rating'])) {
            $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
        }

        // Кэш поста сбрасываем после коммита: иначе параллельный читатель успеет
        // перезаполнить его старыми данными (B2 ревью 2026-12-12).
        AfterCommit::run(fn () => $this->posts->invalidateCache($post));

        // Прямая запись `tags_array` в обход `UpdatePostTagsAction` (тесты,
        // сидеры, служебные скрипты) — сохраняем инвалидацию кэша связанных
        // тегов. Штатный путь идёт через `saveQuietly()` и событие шлёт Action,
        // поэтому двойного события нет (B1 ревью 2026-12-12).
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
        AfterCommit::run(fn () => $this->posts->invalidateCache($post));
    }

    public function forceDeleted(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post, withOriginal: true));
        AfterCommit::run(fn () => $this->posts->invalidateCache($post));
    }

    public function restored(Post $post): void
    {
        $this->counters->recomputeTags($this->affectedTagIds($post));
        AfterCommit::run(fn () => $this->posts->invalidateCache($post));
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
