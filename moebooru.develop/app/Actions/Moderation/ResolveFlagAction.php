<?php

namespace App\Actions\Moderation;

use App\Models\FlaggedPostDetail;
use App\Models\User;

/**
 * Закрытие жалобы на пост (TZ_DEVELOPER.md 6.5, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: `is_resolved`/`resolved_by`/`resolved_at`,
 * запись `moderation_actions` (действие + причина), опциональное удаление поста
 * (`posts.status = deleted`) и broadcast `PostStatusChanged`.
 * Сейчас `AdminFlaggedController::resolve` ставит только отметку о закрытии.
 *
 * @see docs/pseudocode/Moderation/ResolveFlagAction.md
 * @see docs/dev-phase-06.md
 */
final class ResolveFlagAction
{
    public function execute(User $user, FlaggedPostDetail $flag, bool $deletePost = false): void
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
