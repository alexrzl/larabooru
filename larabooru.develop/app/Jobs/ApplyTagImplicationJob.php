<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Models\TagImplication;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;
use App\Services\Tags\RelatedTagsService;
use App\Support\Tags\PostTagArrays;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Применение одобренной импликации к существующим постам (TZ_DEVELOPER.md 6.2).
 *
 * Посты с предикатом получают консеквент; `tags_array` пересчитывается,
 * счётчики обновляются. Идемпотентен (проверка уже привязанного тега).
 */
#[Tries(3)]
final class ApplyTagImplicationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $implicationId)
    {
        $this->onQueue('default');
    }

    public function handle(CountersService $counters, RelatedTagsService $related, PostRepository $postsRepo): void
    {
        $implication = TagImplication::query()->find($this->implicationId);

        if ($implication === null) {
            return;
        }

        $predicate = Tag::query()->find((int) $implication->predicate_id);
        $consequentId = (int) $implication->consequent_id;

        if ($predicate === null || (int) $predicate->getKey() === $consequentId) {
            return;
        }

        $added = false;

        $predicate->posts()->chunkById(500, static function ($posts) use ($consequentId, $postsRepo, &$added): void {
            $postIds = [];

            foreach ($posts as $post) {
                if ($post->tags()->whereKey($consequentId)->exists()) {
                    continue;
                }

                $post->tags()->attach($consequentId);
                PostTagArrays::sync($post);
                $postIds[] = (int) $post->getKey();
                $added = true;
            }

            $postsRepo->invalidateCacheForMany($postIds);
        });

        // Постов с предикатом не было (или консеквент уже стоял у всех) —
        // пересчитывать и инвалидировать нечего.
        if (! $added) {
            return;
        }

        // Состав предиката не изменился — пересчитываем только консеквент.
        $counters->recomputeTags([$consequentId]);

        $consequent = Tag::query()->find($consequentId);
        $relatedIds = $related->invalidateByNames(array_values(array_filter(
            [$predicate->name, $consequent?->name],
            static fn (mixed $name): bool => is_string($name) && $name !== '',
        )));

        if ($relatedIds !== []) {
            RecomputeRelatedTagsJob::dispatch($relatedIds);
        }
    }
}
