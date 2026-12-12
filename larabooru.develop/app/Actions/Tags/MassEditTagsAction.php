<?php

namespace App\Actions\Tags;

use App\Actions\Posts\UpdatePostTagsAction;
use App\Jobs\RecomputeRelatedTagsJob;
use App\Models\Post;
use App\Models\User;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;
use App\Services\Tags\RelatedTagsService;
use App\Services\Tags\TagResolverService;

/**
 * Массовое редактирование тегов (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Для каждого поста: `текущие − remove + add`. Пишем через тихий вариант
 * `UpdatePostTagsAction::executeQuietly()` (история и канонический порядок —
 * как при обычной правке), но без per-post пересчёта счётчиков и события
 * `PostTagsUpdated`. A3/B1 ревью 2026-12-12: затронутые теги копятся по всем
 * постам (в множествах — без роста дублей), по каждому чанку сбрасывается
 * `post:{id}`-кэш, в конце — один `recomputeTags()` и одна инвалидация кэша
 * связанных тегов. Пакеты по 200: длинную транзакцию не держим.
 *
 * @see docs/pseudocode/Tags/MassEditTagsAction.md
 */
final class MassEditTagsAction
{
    public function __construct(
        private readonly TagResolverService $resolver,
        private readonly UpdatePostTagsAction $updateTags,
        private readonly CountersService $counters,
        private readonly RelatedTagsService $related,
        private readonly PostRepository $posts,
    ) {}

    /**
     * @param  list<int>  $postIds
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @return int сколько постов затронуто
     */
    public function execute(User $user, array $postIds, array $add, array $remove): int
    {
        $addNames = $this->resolver->resolve($add);
        $removeNames = array_map($this->resolver->normalizeName(...), $remove);

        $affected = 0;
        /** @var array<int, true> $tagIds */
        $tagIds = [];
        /** @var array<string, true> $tagNames */
        $tagNames = [];

        foreach (array_chunk(array_values(array_unique($postIds)), 200) as $chunk) {
            $chunkPostIds = [];

            Post::query()->whereIn('id', $chunk)->each(function (Post $post) use ($user, $addNames, $removeNames, &$affected, &$tagIds, &$tagNames, &$chunkPostIds): void {
                $current = $post->tags()->pluck('tags.name')->map(static fn (mixed $name): string => (string) $name)->all();

                $next = array_values(array_unique([...array_diff($current, $removeNames), ...$addNames]));

                $result = $this->updateTags->executeQuietly($user, $post, $next);

                if ($result['before'] !== $result['after']) {
                    foreach ($result['tag_ids'] as $tagId) {
                        $tagIds[$tagId] = true;
                    }

                    foreach ([...$result['before'], ...$result['after']] as $name) {
                        $tagNames[$name] = true;
                    }
                }

                $chunkPostIds[] = (int) $post->getKey();
                $affected++;
            });

            // `saveQuietly` в PostTagArrays не сбрасывает `post:{id}`-кэш.
            $this->posts->invalidateCacheForMany($chunkPostIds);
        }

        if ($tagIds !== []) {
            $this->counters->recomputeTags(array_keys($tagIds));

            $relatedIds = $this->related->invalidateByNames(array_keys($tagNames));

            if ($relatedIds !== []) {
                RecomputeRelatedTagsJob::dispatch($relatedIds);
            }
        }

        return $affected;
    }
}
