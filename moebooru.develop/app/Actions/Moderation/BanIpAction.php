<?php

namespace App\Actions\Moderation;

use App\Models\IpBan;
use App\Models\ModerationAction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Бан IP-адреса (TZ_DEVELOPER.md 6.5, AI-Фаза 6).
 *
 * `ip_bans.ip_addr` уникален (ТЗ 4.3), поэтому повторный бан обновляет запись,
 * а не создаёт вторую. Пишется `moderation_actions` (subject_type `ip_bans`,
 * `subject_id` пустой — в `metadata` адрес). Применение бана к запросам —
 * зона разработчика (middleware), здесь только данные.
 *
 * @see docs/pseudocode/Moderation/BanIpAction.md
 */
final class BanIpAction
{
    public function execute(User $user, string $ip, ?string $reason = null, ?Carbon $expiresAt = null): IpBan
    {
        $address = strtolower(trim($ip));

        $ban = DB::transaction(function () use ($user, $address, $reason, $expiresAt): IpBan {
            $ban = IpBan::query()->firstOrNew(['ip_addr' => $address]);

            $ban->fill([
                'reason' => $reason,
                'expires_at' => $expiresAt,
                'banned_by' => $user->getKey(),
            ])->save();

            ModerationAction::query()->create([
                'actor_id' => $user->getKey(),
                'action' => 'ip_ban',
                'subject_type' => 'ip_bans',
                'subject_id' => null,
                'reason' => $reason,
                'metadata' => [
                    'ip' => $address,
                    'ip_ban_id' => $ban->getKey(),
                    'expires_at' => $expiresAt?->toIso8601String(),
                ],
            ]);

            return $ban;
        });

        return $ban;
    }
}
