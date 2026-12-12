<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Services\Tags\RelatedTagsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Пересчёт кэша связанных тегов (TZ_DEVELOPER.md 4.2, Фаза 4).
 *
 * Запускается слушателем `PostTagsUpdated` после сброса кэша затронутых тегов,
 * а также напрямую массовыми путями, которые обновляют кэш одним проходом
 * (`ApplyTagAliasJob`, `ApplyTagImplicationJob`, `RewriteTagArraysJob`,
 * `MassEditTagsAction`).
 */
#[Tries(3)]
final class RecomputeRelatedTagsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  list<int>  $tagIds
     */
    public function __construct(public readonly array $tagIds)
    {
        $this->onQueue('default');
    }

    public function handle(RelatedTagsService $relatedTags): void
    {
        Tag::query()
            ->whereIn('id', $this->tagIds)
            ->each(fn (Tag $tag) => $relatedTags->refresh($tag));
    }
}
