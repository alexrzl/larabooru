<?php

namespace App\Jobs;

use App\Events\PostScoreChanged;
use App\Models\Post;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Троттлинг `PostScoreChanged` — не чаще раза в 5 секунд на пост
 * (TZ_DEVELOPER.md 5.3, ADR-0021).
 *
 * Голосование вызывает **этот джоб**, а не событие напрямую. Уникальность
 * (`ShouldBeUnique` + `uniqueFor = 5`) склеивает серию быстрых голосов в один
 * broadcast, задержка даёт оценке «устояться», а перед отправкой джоб
 * перечитывает пост — в payload уходит актуальный `score`.
 */
final class BroadcastPostScoreChangedJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Секунды, в течение которых повторный диспатч по тому же посту игнорируется. */
    public int $uniqueFor = 5;

    public function __construct(public readonly int $postId) {}

    public function uniqueId(): string
    {
        return 'post-score:'.$this->postId;
    }

    public function handle(): void
    {
        $post = Post::query()->find($this->postId);

        if ($post !== null) {
            PostScoreChanged::dispatch($post);
        }
    }
}
