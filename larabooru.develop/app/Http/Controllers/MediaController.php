<?php

namespace App\Http\Controllers;

use App\Contracts\MediaStorage;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\UserProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Раздача медиа-файлов (TZ_DEVELOPER.md 3.3, ADR-0013, ADR-0020).
 *
 * Отдаётся только файл, привязанный к владельцу: посту (`post_files`/`post_frames`)
 * или профилю пользователя (`user_profiles.avatar_path`). Файл без владельца
 * (осиротевший, `tmp/`) — 404: иначе он обходил бы удаление и приватность (Д1).
 *
 * `public` и `unlisted` посты доступны всем (в т.ч. гостям), `private` — только автору
 * и стаффу; остальным 404, чтобы не раскрывать существование поста.
 * Сами имена файлов — MD5, перебор неудобен.
 */
final class MediaController extends Controller
{
    public function __invoke(Request $request, MediaStorage $storage, string $path): Response
    {
        $path = $this->canonicalPath($path);

        if ($path === null) {
            abort(404);
        }

        $exists = false;
        $mime = 'application/octet-stream';

        try {
            $exists = $storage->exists($path);

            if ($exists) {
                $mime = $storage->disk()->mimeType($path) ?: $mime;
            }
        } catch (Throwable) {
            // `PathTraversalDetected`/`CorruptedPathDetected` (Flysystem) и прочие
            // ошибки нормализации — это «файла нет», а не 500 (Н2).
            $exists = false;
        }

        if (! $exists) {
            abort(404);
        }

        $post = $this->owningPost($path);

        if ($post !== null) {
            // Единая точка правды по видимости поста (ADR-0020), включая
            // `private`, `status = deleted` и мягко удалённые (Д1).
            abort_unless(Gate::allows('view', $post), 404);
        } elseif (! $this->isAvatar($path)) {
            abort(404);
        }

        return $this->fileResponse(
            $storage,
            $path,
            $mime,
            $this->isPubliclyCacheable($post),
            $this->wantsDownload($request),
        );
    }

    /**
     * Принудительное скачивание (`?download=1`, волна 13).
     *
     * Это опция, а не поведение по умолчанию: прямые ссылки на медиа и превью
     * по-прежнему открываются в браузере, а блок «Опции» просит вложение.
     */
    private function wantsDownload(Request $request): bool
    {
        $value = $request->query('download');

        return is_string($value) && in_array(strtolower($value), ['1', 'true', 'yes'], true);
    }

    /**
     * Путь принимается только в каноническом виде: тогда нормализация Flysystem
     * (внутри `exists()`/`mimeType()`) ничего не меняет и не может разойтись с
     * точным сравнением в БД (Д1, вектор 2 — обход проверки видимости через `./`).
     */
    private function canonicalPath(string $path): ?string
    {
        if ($path === '' || str_contains($path, '\\') || trim($path) !== $path) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $path) === 1) {
            return null;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $path;
    }

    /**
     * Пост, которому принадлежит файл (через `post_files` или `post_frames`).
     *
     * `withTrashed()` — чтобы удалённый пост был найден и решение принимала политика
     * (стаффу медиа нужно для модерации), а не «потеря владельца» с публичной отдачей.
     */
    private function owningPost(string $path): ?Post
    {
        $file = PostFile::query()->where('path', $path)->first()
            ?? PostFrame::query()->where('file_path', $path)->first();

        if ($file === null) {
            return null;
        }

        return Post::withTrashed()->find($file->post_id);
    }

    /**
     * Файл аватара: владелец — профиль пользователя (аватары публичны).
     */
    private function isAvatar(string $path): bool
    {
        return UserProfile::query()->where('avatar_path', $path)->exists();
    }

    /**
     * Публичный годовой кэш — только для контента, который виден всем:
     * аватары, `public`/`unlisted` активные посты. Приватное и скрытое кэшировать
     * публично нельзя (Д1: ошибочный ответ «залипал» в браузерах на год).
     */
    private function isPubliclyCacheable(?Post $post): bool
    {
        if ($post === null) {
            return true;
        }

        return $post->status === Post::STATUS_ACTIVE
            && $post->visibility !== Post::VISIBILITY_PRIVATE;
    }

    private function fileResponse(
        MediaStorage $storage,
        string $path,
        string $mime,
        bool $public,
        bool $download = false,
    ): Response {
        $headers = ['Content-Type' => $mime];

        if ($download || ! $this->isInlineMime($mime)) {
            // HTML/SVG и прочие не-медиа типы отдаём только как файл (С19):
            // иначе они исполнялись бы на origin приложения при прямом переходе.
            // `?download=1` включает тот же режим для обычных картинок/видео.
            $headers['Content-Disposition'] = 'attachment; filename="'.$this->safeFileName($path).'"';
        }

        $response = response()->file($storage->absolutePath($path), $headers);

        // `response()->file()` — это BinaryFileResponse: он помечает ответ публичным
        // и превращает `private` в «no-store, public». Заголовок кэша задаём
        // последним, чтобы итоговое значение было нашим (С19).
        $response->headers->set(
            'Cache-Control',
            $public ? 'public, max-age=31536000, immutable' : 'private, no-store',
        );

        return $response;
    }

    /**
     * Типы, которые можно показывать прямо в браузере. SVG исключён: он исполняет
     * скрипты на origin приложения (С19).
     */
    private function isInlineMime(string $mime): bool
    {
        if (str_starts_with($mime, 'image/')) {
            return ! str_contains($mime, 'svg');
        }

        return str_starts_with($mime, 'video/') || str_starts_with($mime, 'audio/');
    }

    private function safeFileName(string $path): string
    {
        return (string) preg_replace('/[^A-Za-z0-9._-]/', '_', basename($path));
    }
}
