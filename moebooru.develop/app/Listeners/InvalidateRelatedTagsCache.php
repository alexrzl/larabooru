<?php

namespace App\Listeners;

use App\Events\PostTagsUpdated;
use App\Jobs\RecomputeRelatedTagsJob;
use App\Services\Tags\RelatedTagsService;

/**
 * Сброс кэша связанных тегов при изменении тегов поста
 * (TZ_DEVELOPER.md 4.2, Фаза 4).
 *
 * Инвалидация синхронная (чтобы чтение сразу не отдавало устаревшее значение),
 * пересчёт — в очереди (`RecomputeRelatedTagsJob`).
 */
final class InvalidateRelatedTagsCache
{
    public function __construct(private readonly RelatedTagsService $relatedTags) {}

    public function handle(PostTagsUpdated $event): void
    {
        $names = array_values(array_unique(array_merge($event->tags, $event->previousTags)));

        $tagIds = $this->relatedTags->invalidateByNames($names);

        if ($tagIds !== []) {
            RecomputeRelatedTagsJob::dispatch($tagIds);
        }
    }
}
