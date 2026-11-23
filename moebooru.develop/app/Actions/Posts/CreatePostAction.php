<?php

namespace App\Actions\Posts;

use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use App\Models\User;
use App\Support\Media\MediaType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Создание поста с файлом (TZ_DEVELOPER.md 3.4, AI-Фаза 7 — upload для API).
 *
 * Дедупликация по MD5, запись `posts` (status `pending`), временный файл в
 * медиа-диск, диспатч обработки (`ProcessUploadedPostJob`/`ProcessUploadedVideoJob`).
 * Теги применяет обработка через `UpdatePostTagsAction` (единая точка).
 * Веб-контроллер пока содержит ту же логику инлайн — переедет сюда в Фазе 6/8.
 */
final class CreatePostAction
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $tags
     */
    public function execute(User $user, array $data, UploadedFile $file, array $tags = []): Post
    {
        // Расширение — по содержимому файла, а не по имени от клиента (С23):
        // от него зависят и обработчик, и `posts.file_ext`, и имя временного файла.
        $extension = MediaType::extensionFor($file);
        $isVideo = in_array($extension, (array) config('media.allowed.video_extensions', []), true);
        $md5 = (string) md5_file((string) $file->getRealPath());

        if (Post::query()->where('md5', $md5)->exists()) {
            throw ValidationException::withMessages(['file' => __('common.upload_duplicate')]);
        }

        $post = Post::query()->create([
            'user_id' => $user->getKey(),
            'md5' => $md5,
            'file_ext' => $extension,
            'file_size' => (int) $file->getSize(),
            'width' => 0,
            'height' => 0,
            'rating' => $data['rating'] ?? Post::RATING_SAFE,
            'visibility' => $data['visibility'] ?? Post::VISIBILITY_PUBLIC,
            'status' => Post::STATUS_PENDING,
            'source' => $data['source'] ?? null,
        ]);

        $tempPath = 'tmp/'.Str::uuid().'.'.$extension;
        $file->storeAs('tmp', basename($tempPath), ['disk' => (string) config('media.disk', 'media')]);

        if ($isVideo) {
            ProcessUploadedVideoJob::dispatch($post->id, $tempPath, $tags);
        } else {
            ProcessUploadedPostJob::dispatch($post->id, $tempPath, $tags);
        }

        return $post;
    }
}
