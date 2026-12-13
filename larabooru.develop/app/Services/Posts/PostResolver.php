<?php

namespace App\Services\Posts;

use App\Models\Post;

/**
 * Гибридный адрес поста (решение D-1), вынесен из `PostController` (G6).
 *
 * Числовой id резолвит только публичный активный пост (иначе 404, не раскрывая
 * существование); ULID — любой, дальше решает политика `PostPolicy::view`.
 */
final class PostResolver
{
    public function resolve(string $key): ?Post
    {
        return ctype_digit($key)
            ? Post::query()->listed()->active()->whereKey((int) $key)->first()
            : Post::query()->where('ulid', $key)->first();
    }
}
