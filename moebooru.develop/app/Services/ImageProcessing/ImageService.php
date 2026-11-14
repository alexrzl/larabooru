<?php

namespace App\Services\ImageProcessing;

use App\DTO\ImageData;
use Illuminate\Http\UploadedFile;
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
     * @return list<string> абсолютные пути сохранённых кадров (0.webp, 1.webp, …)
     */
    public function extractFrames(string $path, string $directory, int $maxFrames = 60): array
    {
        $image = $this->manager->decodePath($path);
        $total = $image->count();

        if ($total <= 1) {
            return [];
        }

        $frames = [];
        $count = min($total, $maxFrames);

        // sliceAnimation() модифицирует изображение на месте, поэтому каждый кадр
        // вырезается из свежего декодированного оригинала.
        for ($index = 0; $index < $count; $index++) {
            $framePath = $directory.'/'.$index.'.webp';

            $this->manager->decodePath($path)
                ->sliceAnimation($index, 1)
                ->encodeUsingFormat(Format::WEBP, quality: 80)
                ->save($framePath);

            $frames[] = $framePath;
        }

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
