<?php

namespace App\Jobs;

use App\Events\PostStatusChanged;
use App\Models\FlaggedPostDetail;
use App\Models\ModerationAction;
use App\Models\Post;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Автоскрытие поста по числу жалоб (TZ_DEVELOPER.md 6.5, AI-Фаза 6).
 *
 * Порог — `config('moderation.autoflag_threshold')` (по умолчанию 3, согласовано
 * с владельцем 2026-11-22, `0` — выключено). При достижении поста переводится
 * в `status = flagged`, пишется `moderation_actions` (`auto_flag`, actor = null)
 * и отправляется `PostStatusChanged`. Только для `active`-постов: уже скрытые
 * не трогаем, иначе каждый новый флаг перезаписывал бы статус.
 *
 * Считаются только **разные** пользователи, и автор поста не считается: иначе
 * один аккаунт тремя жалобами скрывал бы чужой пост (B20). Жалобы с
 * `user_id = NULL` (аккаунт удалён, `nullOnDelete`) не считаются — за ними не
 * стоит различимый пользователь.
 */
#[Tries(3)]
final class AutoFlagPostJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $postId)
    {
        $this->onQueue('moderation');
    }

    public function handle(): void
    {
        $threshold = (int) config('moderation.autoflag_threshold', 3);

        if ($threshold <= 0) {
            return;
        }

        $post = Post::query()->find($this->postId);

        if ($post === null || $post->status !== Post::STATUS_ACTIVE) {
            return;
        }

        $pending = FlaggedPostDetail::query()
            ->where('post_id', $post->getKey())
            ->where('is_resolved', false)
            ->whereNotNull('user_id')
            // Автор не может автоскрыть собственный пост своими же жалобами.
            ->where('user_id', '!=', $post->user_id)
            ->distinct()
            ->count('user_id');

        if ($pending < $threshold) {
            return;
        }

        $post->update(['status' => Post::STATUS_FLAGGED]);

        ModerationAction::query()->create([
            'actor_id' => null,
            'action' => 'auto_flag',
            'subject_type' => 'posts',
            'subject_id' => $post->getKey(),
            'reason' => 'auto_threshold',
            'metadata' => ['pending_flags' => $pending, 'threshold' => $threshold],
        ]);

        PostStatusChanged::dispatch($post);
    }
}
