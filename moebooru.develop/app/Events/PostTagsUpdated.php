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
 * В обычном потоке событие отправляет `UpdatePostTagsAction` (Фаза 6); до её
 * появления — наблюдатель `PostObserver` при изменении `tags_array`.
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
