<?php

namespace App\Actions\Tags;

use App\Models\User;

/**
 * Массовое редактирование тегов (TZ_DEVELOPER.md 4.2, 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: применение добавления/удаления тегов
 * к набору постов чанками, с резолвом имён, историей (`post_tag_histories`),
 * пересчётом счётчиков и инвалидацией кэша. Операция идемпотентна по постам.
 *
 * @see docs/pseudocode/Tags/MassEditTagsAction.md
 * @see docs/dev-phase-06.md
 */
final class MassEditTagsAction
{
    /**
     * @param  list<int>  $postIds
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @return int сколько постов затронуто
     */
    public function execute(User $user, array $postIds, array $add, array $remove): int
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
