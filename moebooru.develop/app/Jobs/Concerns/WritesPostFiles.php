<?php

namespace App\Jobs\Concerns;

use App\Models\Post;
use App\Models\PostFile;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Запись артефактов поста в `post_files` (ADR-0019: единственный источник пути).
 */
trait WritesPostFiles
{
    protected function writeFileRow(Post $post, string $type, string $path, ?int $width = null, ?int $height = null, ?int $crc32 = null): void
    {
        $disk = Storage::disk($this->mediaDisk());

        PostFile::query()->updateOrCreate(
            ['post_id' => $post->id, 'type' => $type],
            [
                'disk' => $this->mediaDisk(),
                'path' => $path,
                'width' => $width,
                'height' => $height,
                'size' => $disk->exists($path) ? $disk->size($path) : null,
                'crc32' => $crc32,
            ],
        );
    }

    /**
     * @param  list<string>  $conversions
     */
    protected function writeConversionRows(Post $post, Media $media, array $conversions): void
    {
        $disk = Storage::disk($this->mediaDisk());

        foreach ($conversions as $conversion) {
            $path = $media->getPathRelativeToRoot($conversion);

            if ($disk->exists($path)) {
                $this->writeFileRow($post, $conversion, $path);
            }
        }
    }

    protected function mediaDisk(): string
    {
        return (string) config('media.disk', 'media');
    }
}
