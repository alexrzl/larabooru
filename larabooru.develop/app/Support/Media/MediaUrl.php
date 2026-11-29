<?php

namespace App\Support\Media;

use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;

/**
 * URL медиа-файлов поста (ADR-0019: пути живут только в `post_files`/`post_frames`).
 *
 * Ссылки ведут на `GET /media/{path}` — контроллер учитывает видимость поста
 * (ADR-0020), поэтому приватные посты не утекают наружу.
 */
final class MediaUrl
{
    public static function forPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return route('media.show', ['path' => $path]);
    }

    public static function original(Post $post): ?string
    {
        return self::versionedUrl($post, PostFile::TYPE_ORIGINAL);
    }

    public static function preview(Post $post): ?string
    {
        return self::versionedUrl($post, PostFile::TYPE_PREVIEW);
    }

    public static function sample(Post $post): ?string
    {
        return self::versionedUrl($post, PostFile::TYPE_SAMPLE);
    }

    /**
     * JPG полного размера (есть только у PNG-оригиналов).
     */
    public static function originalJpg(Post $post): ?string
    {
        return self::versionedUrl($post, PostFile::TYPE_ORIGINAL_JPG);
    }

    /**
     * Кадры анимации/видео (`post_frames.file_path`, порядок по `frame_index`).
     *
     * @return list<string>
     */
    public static function frames(Post $post): array
    {
        /** @var list<string> $urls */
        $urls = PostFrame::query()
            ->where('post_id', $post->getKey())
            ->where('is_active', true)
            ->orderBy('frame_index')
            ->pluck('file_path')
            ->map(static fn (mixed $path): ?string => self::forPath(is_string($path) ? $path : null))
            ->filter()
            ->values()
            ->all();

        return $urls;
    }

    /**
     * Все файлы поста (для `PostDetailResource`).
     *
     * @return array{original: string|null, preview: string|null, sample: string|null, frames: list<string>}
     */
    public static function files(Post $post): array
    {
        return [
            'original' => self::original($post),
            'preview' => self::preview($post),
            'sample' => self::sample($post),
            'original_jpg' => self::originalJpg($post),
            'frames' => self::frames($post),
        ];
    }

    /**
     * URL с версией файла: `/media/{path}` отдаётся как `immutable` на год,
     * поэтому после перегенерации производных (изменился размер файла) ссылка
     * обязана измениться — иначе браузер показывает старый кэш (например,
     * статичный sample вместо анимированного).
     */
    private static function versionedUrl(Post $post, string $type): ?string
    {
        // Ленивая загрузка связи — только если её не предзагрузили: иначе каждый
        // вызов (preview/sample/original) делал отдельный запрос к `post_files`
        // (B17, волна 4). `loadMissing` кэширует результат на модели.
        $post->loadMissing('files');

        $file = $post->files->firstWhere('type', $type);

        if (! $file instanceof PostFile || $file->path === '') {
            return null;
        }

        $url = self::forPath($file->path);

        return $url !== null && $file->size !== null ? $url.'?v='.$file->size : $url;
    }
}
