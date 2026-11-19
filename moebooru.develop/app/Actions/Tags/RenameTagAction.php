<?php

namespace App\Actions\Tags;

use App\Models\Tag;
use App\Models\User;

/**
 * Переименование тега (TZ_DEVELOPER.md 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: смена `name`/`slug`, правка массивов
 * `posts.tags_array` (детач/аттач `post_tag` не нужен — связь по id), инвалидация
 * кэша `related`. `search_vector` пересчитывает триггер (ТЗ 4.4).
 *
 * @see docs/pseudocode/Tags/RenameTagAction.md
 * @see docs/dev-phase-06.md
 */
final class RenameTagAction
{
    /**
     * @param  array<string, mixed>  $data  результат `UpdateTagRequest::validated()`
     */
    public function execute(User $user, Tag $tag, array $data): Tag
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
