<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;

/**
 * Установка тегов поста (TZ_DEVELOPER.md 4.2, 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: резолв имён (`TagResolverService`),
 * синхронизация `post_tag`, денормализация `posts.tags_array`, запись
 * `post_tag_histories`, пересчёт счётчиков и инвалидация кэша `related`.
 * Правка тегов — единственный путь: `posts.tags_array` руками не меняется.
 *
 * @see docs/pseudocode/Tags/UpdatePostTagsAction.md
 * @see docs/dev-phase-06.md
 */
final class UpdatePostTagsAction
{
    /**
     * @param  list<string>  $tags  имена тегов в нижнем регистре
     */
    public function execute(User $user, Post $post, array $tags): Post
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
