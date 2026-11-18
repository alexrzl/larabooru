<?php

namespace App\Observers;

use App\Jobs\BroadcastPostScoreChangedJob;
use App\Models\PostVote;
use App\Services\Counters\CountersService;

/**
 * Счётчики поста от голосов: `posts.score` (TZ_DEVELOPER.md 4.3, 6.4)
 * и real-time-событие `PostScoreChanged` с троттлингом 5 секунд (6, ADR-0021).
 */
final class PostVoteObserver
{
    public function __construct(private readonly CountersService $counters) {}

    public function saved(PostVote $vote): void
    {
        $this->counters->recomputePosts([$vote->post_id]);
        $this->broadcastScore($vote->post_id);
    }

    public function deleted(PostVote $vote): void
    {
        $this->counters->recomputePosts([$vote->post_id]);
        $this->broadcastScore($vote->post_id);
    }

    /**
     * Оценку отправляем не сразу: джоб уникален на 5 секунд, поэтому серия
     * голосов даёт один broadcast с итоговым score.
     */
    private function broadcastScore(int $postId): void
    {
        BroadcastPostScoreChangedJob::dispatch($postId)->delay(now()->addSeconds(5));
    }
}
