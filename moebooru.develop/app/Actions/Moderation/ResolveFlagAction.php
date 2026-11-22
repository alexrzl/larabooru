<?php

namespace App\Actions\Moderation;

use App\Events\PostStatusChanged;
use App\Models\FlaggedPostDetail;
use App\Models\ModerationAction;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Закрытие жалобы на пост (TZ_DEVELOPER.md 6.5, AI-Фаза 6).
 *
 * Два исхода: оставить пост (жалоба отклонена) или удалить пост
 * (`status = deleted`) — второй передаётся флагом `delete_post` из админки.
 * В обоих случаях пишется `moderation_actions` (аудит модерации), при удалении
 * отправляется `PostStatusChanged` в `post.{ulid}`. Повторное закрытие — ошибка.
 *
 * @see docs/pseudocode/Moderation/ResolveFlagAction.md
 */
final class ResolveFlagAction
{
    public function execute(User $user, FlaggedPostDetail $flag, bool $deletePost = false): void
    {
        if ($flag->is_resolved) {
            throw ValidationException::withMessages(['flag' => __('common.flag_already_resolved')]);
        }

        DB::transaction(function () use ($user, $flag, $deletePost): void {
            $flag->update([
                'is_resolved' => true,
                'resolved_by' => $user->getKey(),
                'resolved_at' => now(),
            ]);

            $post = $flag->post;

            if ($deletePost && $post !== null) {
                $post->update(['status' => Post::STATUS_DELETED]);
                PostStatusChanged::dispatch($post);
            }

            ModerationAction::query()->create([
                'actor_id' => $user->getKey(),
                'action' => $deletePost ? 'flag_delete' : 'flag_resolve',
                'subject_type' => $post?->getMorphClass() ?? Post::class,
                'subject_id' => $flag->post_id,
                'reason' => $flag->reason,
                'metadata' => ['flag_id' => $flag->getKey()],
            ]);
        });
    }
}
