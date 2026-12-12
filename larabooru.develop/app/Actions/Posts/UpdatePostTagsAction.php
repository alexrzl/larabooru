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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        $beforeTags = $post->tags()->get();
        $before = Tag::sortCanonical($beforeTags);
        $beforeIds = $beforeTags->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

        DB::transaction(function () use ($post, $user, $ids, $before, $after): void {
            $post->tags()->sync($ids);

            PostTagArrays::sync($post);

            if ($before !== $after) {
                PostTagHistory::query()->create([
                    'post_id' => $post->getKey(),
                    'user_id' => $user->getKey(),
                    'tags_before' => $before,
                    'tags_after' => $after,
                    'created_at' => now(),
                ]);
            }
        });

        return [
            'before' => $before,
            'after' => $after,
            'tag_ids' => array_values(array_unique([...$beforeIds, ...$ids])),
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

            $tag = Tag::query()->firstOrCreate(
                ['name' => $name],
                ['slug' => Tag::generateUniqueSlug($name), 'category' => Tag::CATEGORY_GENERAL],
            );

            $existing->put($tag->name, $tag);
        }

        return $existing;
    }
}
