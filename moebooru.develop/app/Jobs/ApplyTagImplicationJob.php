<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Models\TagImplication;
use App\Services\Counters\CountersService;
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

    public function handle(CountersService $counters): void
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

        $predicate->posts()->chunkById(500, static function ($posts) use ($consequentId): void {
            foreach ($posts as $post) {
                if ($post->tags()->whereKey($consequentId)->exists()) {
                    continue;
                }

                $post->tags()->attach($consequentId);
                PostTagArrays::sync($post);
            }
        });

        $counters->recomputeTags([(int) $predicate->getKey(), $consequentId]);
    }
}
