<?php

namespace App\Actions\Tags;

use App\Models\TagImplication;
use App\Models\User;

/**
 * Утверждение импликации тегов (TZ_DEVELOPER.md 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: проставить `consequent` всем постам,
 * у которых есть `predicate` (и которых ещё нет), обновить `posts.tags_array`,
 * счётчики и кэш `related`.
 *
 * @see docs/pseudocode/Tags/ApproveTagImplicationAction.md
 * @see docs/dev-phase-06.md
 */
final class ApproveTagImplicationAction
{
    public function execute(User $user, TagImplication $implication): void
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
