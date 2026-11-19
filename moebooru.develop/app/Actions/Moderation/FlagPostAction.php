<?php

namespace App\Actions\Moderation;

use App\Models\Post;
use App\Models\User;

/**
 * Жалоба на пост (TZ_DEVELOPER.md 6.5, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: создание `flagged_post_details`,
 * возможно выставление `posts.status = flagged` и broadcast `PostFlagged`
 * в `moderation.queue`.
 *
 * @see docs/pseudocode/Moderation/FlagPostAction.md
 * @see docs/dev-phase-06.md
 */
final class FlagPostAction
{
    public function execute(User $user, Post $post, string $reason): void
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
