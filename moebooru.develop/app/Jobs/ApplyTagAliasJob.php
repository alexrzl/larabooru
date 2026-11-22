<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Models\TagAlias;
use App\Services\Counters\CountersService;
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

    public function handle(CountersService $counters): void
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

        $source->posts()->chunkById(500, static function ($posts) use ($sourceId, $targetId): void {
            foreach ($posts as $post) {
                $post->tags()->syncWithoutDetaching([$targetId]);
                $post->tags()->detach($sourceId);
                PostTagArrays::sync($post);
            }
        });

        $counters->recomputeTags([$sourceId, $targetId]);

        if ($source->posts()->doesntExist()) {
            $source->delete();
        }
    }
}
