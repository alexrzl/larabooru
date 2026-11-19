<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;

/**
 * Голос за пост (TZ_DEVELOPER.md 6.1, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6 (проверки «не свой пост», «не повторно»,
 * создание `PostVote`, пересчёт `posts.score` и broadcast `PostScoreChanged`
 * через `App\Jobs\BroadcastPostScoreChangedJob`).
 *
 * @see docs/pseudocode/Posts/VotePostAction.md
 * @see docs/dev-phase-06.md
 */
final class VotePostAction
{
    /**
     * @param  int  $score  1 или -1 (см. `VotePostRequest`)
     */
    public function execute(User $user, Post $post, int $score): Post
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
