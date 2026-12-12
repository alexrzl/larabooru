<?php

namespace App\Services\Media;

use App\Models\Post;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/**
 * Структура диска `media` (ADR-0019, TZ_DEVELOPER.md 3.3):
 *
 *  - `originals/{YYYY}/{MM}/{md5}.{ext}` — оригиналы;
 *  - `previews/{md5}/{md5}-preview.webp` и `{md5}-sample.webp` — конверсии одного медиа
 *    (пакет хранит все конверсии медиа в одном каталоге — это его архитектура);
 *  - `frames/{md5}/{index}.webp` — кадры анимаций (коллекция `frames`);
 *  - `responsive/{md5}/` — responsive-изображения (не используются на старте).
 */
final class MediaPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        if ($this->isFrames($media)) {
            return 'frames/'.$this->baseName($media).'/';
        }

        $moments = $media->created_at ?? now();

        return sprintf('originals/%s/%s/', $moments->format('Y'), $moments->format('m'));
    }

    public function getPathForConversions(Media $media): string
    {
        return 'previews/'.$this->baseName($media).'/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return 'responsive/'.$this->baseName($media).'/';
    }

    private function isFrames(Media $media): bool
    {
        return $media->collection_name === 'frames';
    }

    /**
     * База пути — MD5 поста (имена файлов на диске непредсказуемы, ADR-0019).
     */
    private function baseName(Media $media): string
    {
        $model = $media->model;

        if ($model instanceof Post && filled($model->md5)) {
            return (string) $model->md5;
        }

        return (string) pathinfo($media->file_name, PATHINFO_FILENAME);
    }
}
