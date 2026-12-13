<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Models\TagAlias;
use App\Repositories\PostRepository;
use App\Services\Counters\CountersService;
use App\Services\Tags\RelatedTagsService;
use App\Services\Tags\TagResolverService;
use App\Support\Tags\PostTagArrays;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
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
#[Tries(2)]
#[Timeout(900)]
final class ApplyTagAliasJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $aliasId)
    {
        // G5 ревью 2026-12-12: тяжёлая джоба — длинное соединение и своя
        // очередь `tags` (supervisor-tags), иначе её убивает таймаут default.
        $this->onConnection('long');
        $this->onQueue('tags');
    }

    public function uniqueId(): string
    {
        return (string) $this->aliasId;
    }

    public function handle(
        CountersService $counters,
        RelatedTagsService $related,
        PostRepository $postsRepo,
        TagResolverService $resolver,
    ): void {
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

        // B4 ревью 2026-12-12: целевой тег и его транзитивные импликации —
        // один раз до цикла, чтобы посты через алиас не отличались от
        // отредактированных руками (раньше импликации не применялись).
        $targetTagIds = $resolver->applyImplications([$targetId]);

        $source->posts()->chunkById(500, static function ($posts) use ($sourceId, $targetTagIds, $postsRepo): void {
            $postIds = [];

            foreach ($posts as $post) {
                $post->tags()->syncWithoutDetaching($targetTagIds);
                $post->tags()->detach($sourceId);
                PostTagArrays::sync($post);
                $postIds[] = (int) $post->getKey();
            }

            // `saveQuietly` в PostTagArrays не сбрасывает `post:{id}`-кэш.
            $postsRepo->invalidateCacheForMany($postIds);
        });

        // Источник потерял посты; цель и консеквенты — получили.
        $affectedIds = array_values(array_unique([$sourceId, ...$targetTagIds]));
        $counters->recomputeTags($affectedIds);

        $affectedTags = Tag::query()->whereIn('id', $affectedIds)->get();
        $affectedNames = array_values($affectedTags
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all());
        $relatedIds = $related->invalidateByNames($affectedNames);

        if ($relatedIds !== []) {
            RecomputeRelatedTagsJob::dispatch($relatedIds);
        }

        if ($source->posts()->doesntExist()) {
            $source->delete();
        }
    }
}
