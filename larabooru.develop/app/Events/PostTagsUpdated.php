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
 * В обычном потоке событие отправляет `UpdatePostTagsAction` после коммита
 * транзакции (B1 ревью 2026-12-12; `PostTagArrays` сохраняет пост «тихо»).
 * Наблюдатель `PostObserver` отправляет его только при прямой записи
 * `tags_array` в обход Action — чтобы не оставлять кэш связанных тегов
 * протухшим (сидеры, служебные скрипты).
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
