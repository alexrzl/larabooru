<?php

namespace App\Listeners;

use App\Events\PostTagsUpdated;
use App\Jobs\RecomputeRelatedTagsJob;
use App\Services\Tags\RelatedTagsService;
use App\Support\Database\AfterCommit;

/**
 * Сброс кэша связанных тегов при изменении тегов поста
 * (TZ_DEVELOPER.md 4.2, Фаза 4).
 *
 * B2 ревью 2026-12-12: событие может прийти внутри транзакции (например, правка
 * поста + теги в одном `UpdatePostAction`) — инвалидация и постановка пересчёта
 * откладываются до коммита, иначе параллельный читатель успевает положить в кэш
 * старые данные, а по откатанной транзакции ушёл бы лишний пересчёт.
 */
final class InvalidateRelatedTagsCache
{
    public function __construct(private readonly RelatedTagsService $relatedTags) {}

    public function handle(PostTagsUpdated $event): void
    {
        AfterCommit::run(function () use ($event): void {
            $names = array_values(array_unique(array_merge($event->tags, $event->previousTags)));

            $tagIds = $this->relatedTags->invalidateByNames($names);

            if ($tagIds !== []) {
                RecomputeRelatedTagsJob::dispatch($tagIds);
            }
        });
    }
}
