<?php

namespace App\Observers;

use App\Models\PostVote;
use App\Services\Counters\CountersService;

/**
 * Счётчики поста от голосов: `posts.score` (TZ_DEVELOPER.md 4.3, 6.4).
 */
final class PostVoteObserver
{
    public function __construct(private readonly CountersService $counters) {}

    public function saved(PostVote $vote): void
    {
        $this->counters->recomputePosts([$vote->post_id]);
    }

    public function deleted(PostVote $vote): void
    {
        $this->counters->recomputePosts([$vote->post_id]);
    }
}
