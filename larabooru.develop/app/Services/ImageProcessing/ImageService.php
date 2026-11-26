<?php

namespace App\Services\ImageProcessing;

use App\DTO\ImageData;
use Illuminate\Http\UploadedFile;
use Imagick;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Обработка изображений и анимаций (TZ_DEVELOPER.md 3.1, 1.4.3; ADR-0019).
 *
 * Превью 200×200 и сэмпл 1500×1500 для статичных изображений делает Media Library
 * (конверсии), здесь — только метаданные, кадры анимаций и анимированный sample.
 */
final class ImageService
{
    public function __construct(private readonly ImageManager $manager) {}

    /**
     * Метаданные изображения: MD5, CRC32, MIME, размеры, признак анимации.
     */
    public function process(UploadedFile $file): ImageData
    {
        $path = (string) $file->getRealPath();
        $image = $this->manager->decodePath($path);

        return new ImageData(
            md5: (string) md5_file($path),
            crc32: (int) hexdec((string) hash_file('crc32b', $path)),
            mime: (string) $file->getMimeType(),
            extension: strtolower($file->getClientOriginalExtension()),
            size: (int) $file->getSize(),
            width: $image->width(),
            height: $image->height(),
            animated: $image->count() > 1,
        );
    }

    /**
     * Кадры анимации (GIF/WebP) в WebP (TZ_DEVELOPER.md 1.4.3: `post_frames`).
     *
     * С17 пост-ревью 2026-11-23: раньше на каждый кадр вызывался `decodePath()`,
     * то есть файл декодировался заново до 60 раз — 60× CPU/память в очереди
     * `images`. Теперь файл читается один раз (`Imagick`), кадры берутся из уже
     * декодированной последовательности, число кадров ограничено конфигом.
     *
     * @return list<string> абсолютные пути сохранённых кадров (0.webp, 1.webp, …)
     */
    public function extractFrames(string $path, string $directory, ?int $maxFrames = null): array
    {
        $maxFrames ??= (int) config('media.frames.max', 60);

        $animation = new Imagick($path);
        $total = $animation->getNumberImages();

        if ($total <= 1) {
            $animation->clear();

            return [];
        }

        $count = max(0, min($total, $maxFrames));
        $frames = [];

        for ($index = 0; $index < $count; $index++) {
            $animation->setIteratorIndex($index);
            $frame = $animation->getImage();
            $framePath = $directory.'/'.$index.'.webp';

            $frame->setImageFormat('webp');
            $frame->setImageCompressionQuality(80);
            // Н9: кадр — производное, EXIF/GPS ему не нужны.
            $frame->stripImage();
            $frame->writeImage($framePath);
            $frame->clear();

            $frames[] = $framePath;
        }

        $animation->clear();

        return $frames;
    }

    /**
     * Сжатый анимированный sample для GIF/WebP (TZ_DEVELOPER.md 1.4.3).
     *
     * Конверсии Media Library дают статичный кадр, поэтому анимированный sample
     * генерируется здесь (уточнение к ADR-0019).
     */
    public function generateAnimatedSample(
        string $path,
        string $targetPath,
        int $maxDimension = 1500,
        int $quality = 75,
    ): void {
        $this->manager->decodePath($path)
            ->scaleDown(width: $maxDimension, height: $maxDimension)
            ->encodeUsingFormat(Format::WEBP, quality: $quality)
            ->save($targetPath);
    }
}
