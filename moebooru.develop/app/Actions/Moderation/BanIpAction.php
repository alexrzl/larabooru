<?php

namespace App\Actions\Moderation;

use App\Models\IpBan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Бан IP-адреса (TZ_DEVELOPER.md 2.1, 6.5, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: проверка `ip_bans` (один активный бан
 * на адрес), запись `moderation_actions`, применение бана в middleware
 * (`not-banned` для пользователей; отдельная проверка IP — dev).
 * Сейчас `IpBanController::store` делает только insert.
 *
 * @see docs/pseudocode/Moderation/BanIpAction.md
 * @see docs/dev-phase-06.md
 */
final class BanIpAction
{
    public function execute(User $user, string $ip, ?string $reason = null, ?Carbon $expiresAt = null): IpBan
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
