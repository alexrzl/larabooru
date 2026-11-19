<?php

namespace App\Actions\Tags;

use App\Models\TagAlias;
use App\Models\User;

/**
 * Утверждение алиаса тега (TZ_DEVELOPER.md 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: перенос постов с тега-алиаса на целевой
 * тег, удаление алиас-тега, пересчёт счётчиков и инвалидация кэша `related`.
 * Защита от циклов (`a → b → a`) — обязательна.
 *
 * @see docs/pseudocode/Tags/ApproveTagAliasAction.md
 * @see docs/dev-phase-06.md
 */
final class ApproveTagAliasAction
{
    public function execute(User $user, TagAlias $alias): void
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
