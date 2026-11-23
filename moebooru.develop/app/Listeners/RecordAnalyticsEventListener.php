<?php

namespace App\Listeners;

use App\Events\CommentPosted;
use App\Events\PostStatusChanged;
use App\Models\Post;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Model;

/**
 * Перевод доменных событий в аналитические метрики (TZ_DEVELOPER.md, ФАЗА 8.1).
 *
 * Метрики ТЗ 8.2: `users.registered`, `comments.posted`, `posts.uploaded`,
 * `posts.viewed` (middleware `TrackPageView`), `searches.count` (поиск),
 * `users.active` (считается при агрегации).
 */
final class RecordAnalyticsEventListener
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    public function handle(object $event): void
    {
        match (true) {
            $event instanceof Registered => $this->analytics->track('users.registered', ['source' => 'registration'], $this->modelOf($event->user)),
            $event instanceof CommentPosted => $this->analytics->track('comments.posted', [], $event->comment),
            $event instanceof PostStatusChanged => $this->onPostStatus($event),
            default => null,
        };
    }

    private function modelOf(mixed $candidate): ?Model
    {
        return $candidate instanceof Model ? $candidate : null;
    }

    private function onPostStatus(PostStatusChanged $event): void
    {
        // `posts.uploaded` считаем по моменту публикации: пост становится
        // `active` после обработки медиа (ProcessUploaded*Job).
        if ($event->post->status === Post::STATUS_ACTIVE) {
            $this->analytics->track('posts.uploaded', ['post_ulid' => (string) $event->post->ulid], $event->post);
        }
    }
}
