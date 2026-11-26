<?php

namespace App\Events\Concerns;

use App\Models\Post;
use Illuminate\Broadcasting\Channel;

/**
 * Публичный канал `post.{postUlid}` (TZ_DEVELOPER.md 6, ADR-0021).
 *
 * События публичных каналов уходят только для постов, видимых гостю
 * (`public` / `unlisted`, ADR-0020). Для `private`-постов метод возвращает
 * пустой список каналов — broadcast не отправляется вовсе, потому что
 * публичный канал подписки не проверяет права.
 */
trait BroadcastsOnPostChannel
{
    /**
     * @return list<Channel>
     */
    protected function postChannel(Post $post): array
    {
        $visible = in_array($post->visibility, [
            Post::VISIBILITY_PUBLIC,
            Post::VISIBILITY_UNLISTED,
        ], true);

        return $visible ? [new Channel('post.'.$post->ulid)] : [];
    }
}
