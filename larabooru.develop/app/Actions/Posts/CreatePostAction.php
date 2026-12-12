<?php

namespace App\Actions\Posts;

use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use App\Models\User;
use App\Support\Media\MediaSettings;
use App\Support\Media\MediaType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Создание поста с файлом (TZ_DEVELOPER.md 3.4, AI-Фаза 7) — единственная
 * реализация загрузки для веба и API (A1 ревью 2026-12-12).
 *
 * Порядок важен: сначала пишем временный файл, затем строку поста — при сбое
 * второго шага не остаётся осиротевший `pending`-пост. При сбое диспатча
 * откатываем и пост, и файл. Дедупликация по MD5 учитывает мягко удалённые
 * посты (уникальный индекс `posts.md5` держит и их).
 *
 * Публичный пост на время обработки уходит в `unlisted`, после успешной
 * обработки job возвращает ему `public` (согласовано 2026-11-27).
 */
final class CreatePostAction
{
    /**
     * @param  array<string, mixed>  $data  валидированные данные формы/запроса
     */
    public function execute(User $user, array $data, UploadedFile $file): Post
    {
        // Расширение — по содержимому файла, а не по имени от клиента (С23):
        // от него зависят и обработчик, и `posts.file_ext`, и имя временного файла.
        $extension = MediaType::extensionFor($file);

        // Единый источник правды о видеоформатах — настройка админки с фолбэком
        // на `config/media.php` (A1): раньше API смотрел на config напрямую и
        // мог отправить видео в image-джобу.
        $isVideo = in_array($extension, MediaSettings::videoFormats(), true);

        $md5 = (string) md5_file((string) $file->getRealPath());

        // Уникальный индекс `posts.md5` держится и для мягко удалённых постов,
        // поэтому проверяем и их: иначе повторная загрузка ранее удалённого
        // файла пройдёт проверку и упадёт 500 на индексе.
        if (Post::query()->withTrashed()->where('md5', $md5)->exists()) {
            throw $this->duplicate();
        }

        $requestedVisibility = (string) ($data['visibility'] ?? Post::VISIBILITY_PUBLIC);
        $isProcessingPublic = $requestedVisibility === Post::VISIBILITY_PUBLIC;
        $storeVisibility = $isProcessingPublic ? Post::VISIBILITY_UNLISTED : $requestedVisibility;
        $restoreVisibility = $isProcessingPublic ? Post::VISIBILITY_PUBLIC : null;

        $disk = (string) config('media.disk', 'media');
        $tempPath = 'tmp/'.Str::uuid().'.'.$extension;

        if ($file->storeAs('tmp', basename($tempPath), ['disk' => $disk]) === false) {
            throw new RuntimeException('Не удалось сохранить загруженный файл во временный каталог.');
        }

        try {
            $post = Post::query()->create([
                'user_id' => $user->getKey(),
                'md5' => $md5,
                'file_ext' => $extension,
                'file_size' => (int) $file->getSize(),
                'width' => 0,
                'height' => 0,
                'rating' => $data['rating'] ?? Post::RATING_SAFE,
                'visibility' => $storeVisibility,
                'status' => Post::STATUS_PENDING,
                'source' => $data['source'] ?? null,
            ]);
        } catch (Throwable $e) {
            // Любой сбой вставки не должен оставлять temp: чистим симметрично
            // сбою диспатча. Гонку по md5 показываем как ошибку валидации.
            Storage::disk($disk)->delete($tempPath);

            if ($e instanceof UniqueConstraintViolationException
                && str_contains($e->getMessage(), 'posts_md5')) {
                throw $this->duplicate();
            }

            throw $e;
        }

        try {
            $tags = $this->parseTags($data['tags'] ?? null);

            if ($isVideo) {
                ProcessUploadedVideoJob::dispatch($post->id, $tempPath, $tags, null, $restoreVisibility);
            } else {
                ProcessUploadedPostJob::dispatch($post->id, $tempPath, $tags, null, $restoreVisibility);
            }
        } catch (Throwable $e) {
            // Пост и файл — одно целое: без обработки они не нужны.
            $post->forceDelete();
            Storage::disk($disk)->delete($tempPath);

            throw $e;
        }

        return $post;
    }

    /**
     * Токенизация строки тегов. Нормализацию (нижний регистр, `_`) делает
     * `TagResolverService::resolve()` внутри `UpdatePostTagsAction`, поэтому
     * дублировать её здесь не нужно — обе реализации получают один и тот же
     * вход независимо от того, пришёл он из веба или из API.
     *
     * @return list<string>
     */
    private function parseTags(mixed $raw): array
    {
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $tokens = preg_split('/\s+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $tokens;
    }

    private function duplicate(): ValidationException
    {
        return ValidationException::withMessages(['file' => __('common.upload_duplicate')]);
    }
}
