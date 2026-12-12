<?php

namespace App\Events;

use App\Models\Post;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Набор тегов поста изменён (TZ_DEVELOPER.md 4.2, Фаза 4).
 *
 * Слушатель сбрасывает кэш связанных тегов (`tags.cached_related`) для затронутых
 * тегов и запускает `RecomputeRelatedTagsJob`.
 *
 * `UpdatePostTagsAction` (B1 ревью 2026-12-12) может вызвать событие внутри
 * внешней транзакции (например, правка поста и тегов в одном `UpdatePostAction`);
 * `PostTagArrays` сохраняет пост «тихо». Инвалидация related-кэша и постановка
 * `RecomputeRelatedTagsJob` в слушателе откладываются до коммита через
 * `AfterCommit` (B2 ревью 2026-12-12). Наблюдатель `PostObserver` отправляет
 * событие только при прямой записи `tags_array` в обход Action — чтобы не
 * оставлять кэш связанных тегов протухшим (сидеры, служебные скрипты).
 */
final class PostTagsUpdated
{
    use Dispatchable;

    /**
     * @param  list<string>  $tags  новый набор тегов (имена в формате БД)
     * @param  list<string>  $previousTags  прежний набор тегов
     */
    public function __construct(
        public readonly Post $post,
        public readonly array $tags,
        public readonly array $previousTags = [],
    ) {}
}
