<?php

namespace App\Actions\Moderation;

use App\Events\PostFlagged;
use App\Jobs\AutoFlagPostJob;
use App\Models\FlaggedPostDetail;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Жалоба на пост (TZ_DEVELOPER.md 6.5, AI-Фаза 6).
 *
 * Создаёт `flagged_post_details` и отправляет `PostFlagged` в `moderation.queue`
 * (ADR-0021). Статус поста здесь не меняется: автоскрытие по порогу жалоб —
 * `AutoFlagPostJob` (Фаза 6, отдельный пункт). Повторная нерассмотренная жалоба
 * того же пользователя на тот же пост запрещена: быстрая проверка ниже плюс
 * частично-уникальный индекс `flagged_post_details_post_user_unresolved_unique`
 * (миграция 2026_11_29_000000) — последняя линия защиты при гонке.
 *
 * @see docs/pseudocode/Moderation/FlagPostAction.md
 */
final class FlagPostAction
{
    public function execute(User $user, Post $post, string $reason): FlaggedPostDetail
    {
        $alreadyFlagged = FlaggedPostDetail::query()
            ->where('post_id', $post->getKey())
            ->where('user_id', $user->getKey())
            ->where('is_resolved', false)
            ->exists();

        if ($alreadyFlagged) {
            throw ValidationException::withMessages(['reason' => __('common.flag_already')]);
        }

        try {
            $flag = FlaggedPostDetail::query()->create([
                'post_id' => $post->getKey(),
                'user_id' => $user->getKey(),
                'reason' => $reason === '' ? null : $reason,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Гонка двух вкладок/запросов: проверка выше пройдена обеими
            // сторонами, уникальный индекс — последняя линия защиты.
            throw ValidationException::withMessages(['reason' => __('common.flag_already')]);
        }

        PostFlagged::dispatch($flag);

        // Автоскрытие по порогу жалоб (config('moderation.autoflag_threshold')).
        AutoFlagPostJob::dispatch((int) $post->getKey());

        return $flag;
    }
}
