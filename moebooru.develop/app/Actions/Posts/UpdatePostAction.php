<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;

/**
 * Обновление полей поста (TZ_DEVELOPER.md 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6 (смена тегов — только через
 * `UpdatePostTagsAction`, ADR-0010). Псевдокод не требуется: простое CRUD
 * (TZ_DEVELOPER.md 11.2).
 *
 * @see docs/dev-phase-06.md
 */
final class UpdatePostAction
{
    /**
     * @param  array<string, mixed>  $data  результат `UpdatePostRequest::validated()`
     */
    public function execute(User $user, Post $post, array $data): Post
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
