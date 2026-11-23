<?php

namespace App\Actions\Moderation;

use App\Events\UserBanned;
use App\Models\Ban;
use App\Models\ModerationAction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Бан пользователя (TZ_DEVELOPER.md 6.5, AI-Фаза 6).
 *
 * Создаёт/обновляет активный бан (один на пользователя — индекс
 * `(user_id, expires_at)`), пишет `moderation_actions`, инвалидирует сессии
 * (`sessions.user_id`; при redis-драйвере таблица пуста — дальше страхует
 * middleware `not-banned`) и отправляет `UserBanned` в `user.{id}`.
 *
 * @see docs/pseudocode/Moderation/BanUserAction.md
 */
final class BanUserAction
{
    public function execute(User $user, User $target, ?string $reason = null, ?Carbon $expiresAt = null): Ban
    {
        if ((int) $user->getKey() === (int) $target->getKey()) {
            throw ValidationException::withMessages(['user_id' => __('common.ban_self')]);
        }

        $ban = DB::transaction(function () use ($user, $target, $reason, $expiresAt): Ban {
            $ban = Ban::query()
                ->where('user_id', $target->getKey())
                ->where(static fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->first();

            if ($ban === null) {
                $ban = Ban::query()->create([
                    'user_id' => $target->getKey(),
                    'reason' => $reason,
                    'expires_at' => $expiresAt,
                    'banned_by' => $user->getKey(),
                ]);
            } else {
                $ban->update([
                    'reason' => $reason,
                    'expires_at' => $expiresAt,
                    'banned_by' => $user->getKey(),
                ]);
            }

            ModerationAction::query()->create([
                'actor_id' => $user->getKey(),
                'action' => 'ban',
                'subject_type' => 'users',
                'subject_id' => $target->getKey(),
                'reason' => $reason,
                'metadata' => [
                    'ban_id' => $ban->getKey(),
                    'expires_at' => $expiresAt?->toIso8601String(),
                ],
            ]);

            // Инвалидация сессий пользователя (TZ 6.5). При SESSION_DRIVER=redis
            // таблица `sessions` не используется — запрос ничего не удалит.
            DB::table('sessions')->where('user_id', $target->getKey())->delete();

            // Отзыв API-токенов (Д4 пост-ревью): иначе забаненный продолжал работать
            // по уже выданному токену Sanctum.
            $target->tokens()->delete();

            return $ban;
        });

        UserBanned::dispatch($ban);

        return $ban;
    }
}
