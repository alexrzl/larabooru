<?php

namespace App\Support\Posts;

use App\Models\Post;

/**
 * Гибридный адрес поста (решение D-1, ревью 2026-11-28).
 *
 * Правило: у **публичного активного** поста канонический адрес — числовой `id`
 * (он и так открыт); у всех остальных (`unlisted`, `private`, скрытые и
 * находящиеся в обработке) — **только ULID**, потому что числовой id не должен
 * резолвить непубличный пост (иначе перебором `/posts/1..N` видно скрытое).
 *
 * Один источник правила и для ссылок, и для редиректов; на фронтенде —
 * зеркало `resources/js/lib/post-url.ts`.
 */
final class PostUrl
{
    /** Можно ли адресовать пост по числовому id (публичный и активный). */
    public static function isCanonicalById(Post $post): bool
    {
        return $post->visibility === Post::VISIBILITY_PUBLIC
            && $post->status === Post::STATUS_ACTIVE;
    }

    /** Путь поста по правилу гибридного адреса: `/posts/42` или `/posts/{ulid}`. */
    public static function path(Post $post): string
    {
        return '/posts/'.(self::isCanonicalById($post) ? $post->getKey() : $post->ulid);
    }

    /** Абсолютный URL для писем, уведомлений и `rel=canonical`. */
    public static function absolute(Post $post): string
    {
        return url(self::path($post));
    }
}
