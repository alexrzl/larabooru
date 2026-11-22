<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Создание поста с файлом (TZ_DEVELOPER.md 3.4, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: md5-дедупликация, запись `posts`,
 * временный файл в медиа-диск, диспатч `ProcessUploadedPostJob` /
 * `ProcessUploadedVideoJob`, теги через `UpdatePostTagsAction`.
 * Сейчас логика лежит прямо в `PostController::store` — переедет сюда.
 *
 * @see docs/dev-phase-06.md
 */
final class CreatePostAction
{
    /**
     * @param  array<string, mixed>  $data  результат `StorePostRequest::validated()`
     * @param  list<string>  $tags
     */
    public function execute(User $user, array $data, UploadedFile $file, array $tags): Post
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
