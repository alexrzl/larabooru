<?php

namespace App\Actions\Moderation;

use App\Models\Ban;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Бан пользователя (TZ_DEVELOPER.md 2.1, 6.5, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: запись `bans`, запись `moderation_actions`,
 * разлогин активных сессий, broadcast `UserBanned` в `user.{id}`,
 * уведомление администраторов.
 * Сейчас `BanController::store` делает только insert в `bans`.
 *
 * @see docs/pseudocode/Moderation/BanUserAction.md
 * @see docs/dev-phase-06.md
 */
final class BanUserAction
{
    public function execute(User $user, User $target, ?string $reason = null, ?Carbon $expiresAt = null): Ban
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
