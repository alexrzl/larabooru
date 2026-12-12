<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Models\TagAlias;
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
 * Применение одобренного алиаса к уже существующим постам (TZ_DEVELOPER.md 6.2).
 *
 * Переносит посты с тега-источника на целевой тег, пересчитывает
 * `tags_array`/`tags_string` и счётчики. Идемпотентен: повторный запуск на
 * пустом источнике ничего не делает. Сам алиас уже помечен одобренным
 * (`ApproveTagAliasAction`), поэтому резолвер разворачивает имя и без джобы —
 * джоба нужна для старых постов.
 */
#[Tries(3)]
final class ApplyTagAliasJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $aliasId)
    {
        $this->onQueue('default');
    }

    public function handle(CountersService $counters, RelatedTagsService $related, PostRepository $postsRepo): void
    {
        $alias = TagAlias::query()->find($this->aliasId);

        if ($alias === null) {
            return;
        }

        $source = Tag::query()->where('name', $alias->name)->first();
        $targetId = (int) $alias->alias_id;

        if ($source === null || (int) $source->getKey() === $targetId) {
            return;
        }

        $sourceId = (int) $source->getKey();

        $source->posts()->chunkById(500, static function ($posts) use ($sourceId, $targetId, $postsRepo): void {
            $postIds = [];

            foreach ($posts as $post) {
                $post->tags()->syncWithoutDetaching([$targetId]);
                $post->tags()->detach($sourceId);
                PostTagArrays::sync($post);
                $postIds[] = (int) $post->getKey();
            }

            // `saveQuietly` в PostTagArrays не сбрасывает `post:{id}`-кэш.
            $postsRepo->invalidateCacheForMany($postIds);
        });

        $counters->recomputeTags([$sourceId, $targetId]);

        // A3/B1: per-post `PostTagsUpdated` больше не летит (нет событий модели
        // из `saveQuietly`) — кэш связанных тегов обновляем один раз на пачку.
        $target = Tag::query()->find($targetId);
        $relatedIds = $related->invalidateByNames(array_values(array_filter(
            [$source->name, $target?->name],
            static fn (mixed $name): bool => is_string($name) && $name !== '',
        )));

        if ($relatedIds !== []) {
            RecomputeRelatedTagsJob::dispatch($relatedIds);
        }

        if ($source->posts()->doesntExist()) {
            $source->delete();
        }
    }
}
