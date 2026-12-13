<?php

namespace App\Actions\Posts;

use App\Events\PostTagsUpdated;
use App\Models\Post;
use App\Models\PostTagHistory;
use App\Models\Tag;
use App\Models\User;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;
use App\Services\Tags\TagResolverService;
use App\Support\Database\AfterCommit;
use App\Support\Tags\PostTagArrays;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Установка тегов поста (TZ_DEVELOPER.md 6.2, AI-Фаза 6) — единая точка.
 *
 * Делает: нормализацию имён → алиасы → создание отсутствующих тегов →
 * импликации → синхронизацию `post_tag` → канонический `tags_array`/`tags_string`
 * (ADR-0010) → историю (`post_tag_histories`).
 *
 * B1 ревью 2026-12-12: единственная точка пересчёта счётчиков и события
 * `PostTagsUpdated`. `PostTagArrays::sync()` сохраняет пост «тихо»
 * (`saveQuietly`), поэтому наблюдатель не дублирует пересчёт и не шлёт событие
 * внутри транзакции. Тихий вариант `executeQuietly()` используют массовые
 * джобы — они агрегируют затронутые теги и делают один пересчёт в конце.
 *
 * Прямая правка `posts.tags_array` в обход этого действия запрещена.
 *
 * @see docs/pseudocode/Tags/UpdatePostTagsAction.md
 */
final class UpdatePostTagsAction
{
    public function __construct(
        private readonly TagResolverService $resolver,
        private readonly CountersService $counters,
        private readonly PostRepository $posts,
    ) {}

    /**
     * @param  list<string>  $tags  имена как ввёл пользователь
     */
    public function execute(User $user, Post $post, array $tags): Post
    {
        $result = $this->executeQuietly($user, $post, $tags);

        // Состав не изменился — нечего пересчитывать и не о чем уведомлять.
        if ($result['before'] === $result['after']) {
            return $post;
        }

        $this->counters->recomputeTags($result['tag_ids']);
        // Действие могут звать внутри внешней транзакции (`UpdatePostAction`):
        // кэш сбрасываем после её коммита (B2 ревью 2026-12-12).
        AfterCommit::run(fn () => $this->posts->invalidateCache($post));

        PostTagsUpdated::dispatch($post->refresh(), $result['after'], $result['before']);

        return $post;
    }

    /**
     * Применяет теги без пересчёта счётчиков, инвалидации кэша и события.
     *
     * Для массовых джоб: они копят затронутые теги и делают один общий пересчёт.
     *
     * @param  list<string>  $tags
     * @return array{before: list<string>, after: list<string>, tag_ids: list<int>}
     */
    public function executeQuietly(User $user, Post $post, array $tags): array
    {
        $names = $this->resolver->resolve(array_map(static fn (mixed $tag): string => (string) $tag, $tags));

        $tagModels = $this->ensureTagsExist($names);

        $ids = $this->resolver->applyImplications(array_values(
            $tagModels->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all(),
        ));

        $tagsById = Tag::query()->whereIn('id', $ids)->get()->keyBy('id');
        $after = Tag::sortCanonical($tagsById->values());

        // B7 ревью 2026-12-12: состояние «до» читаем под блокировкой поста.
        // Без блокировки две параллельные правки видят одно и то же «до»,
        // пишут ложную историю и могут потерять изменения друг друга.
        $state = DB::transaction(function () use ($post, $user, $ids, $after): array {
            $locked = Post::query()->whereKey($post->getKey())->lockForUpdate()->firstOrFail();

            $beforeTags = $locked->tags()->get();
            $before = Tag::sortCanonical($beforeTags);
            $beforeIds = $beforeTags->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            $locked->tags()->sync($ids);

            PostTagArrays::sync($locked);

            if ($before !== $after) {
                PostTagHistory::query()->create([
                    'post_id' => $locked->getKey(),
                    'user_id' => $user->getKey(),
                    'tags_before' => $before,
                    'tags_after' => $after,
                    'created_at' => now(),
                ]);
            }

            return ['before' => $before, 'before_ids' => $beforeIds];
        });

        // Вызывающий держит исходную модель: отдаём ей актуальные атрибуты
        // (`tags_array` записан тихо в заблокированной копии).
        $post->refresh();

        return [
            'before' => $state['before'],
            'after' => $after,
            'tag_ids' => array_values(array_unique([...$state['before_ids'], ...$ids])),
        ];
    }

    /**
     * @param  list<string>  $names
     * @return Collection<string, Tag>
     */
    private function ensureTagsExist(array $names): Collection
    {
        $existing = Tag::query()->whereIn('name', $names)->get()->keyBy('name');

        foreach ($names as $name) {
            if ($existing->has($name)) {
                continue;
            }

            // B7: `createOrFirst` вместо `firstOrCreate` — при гонке на
            // уникальном `tags.name` второй запрос не падает 500, а получает
            // уже созданный тег. Отдельный catch — редкая гонка по `slug`
            // у разных имён: повторяем со случайным суффиксом.
            try {
                $tag = Tag::query()->createOrFirst(
                    ['name' => $name],
                    ['slug' => Tag::generateUniqueSlug($name), 'category' => Tag::CATEGORY_GENERAL],
                );
            } catch (UniqueConstraintViolationException) {
                $tag = Tag::query()->createOrFirst(
                    ['name' => $name],
                    [
                        'slug' => Tag::generateUniqueSlug($name).'-'.Str::lower(Str::random(6)),
                        'category' => Tag::CATEGORY_GENERAL,
                    ],
                );
            }

            $existing->put($tag->name, $tag);
        }

        return $existing;
    }
}
