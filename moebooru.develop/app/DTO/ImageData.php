<?php

namespace App\DTO;

/**
 * Метаданные изображения после обработки (TZ_DEVELOPER.md 3.1).
 */
final readonly class ImageData
{
    public function __construct(
        public string $md5,
        public int $crc32,
        public string $mime,
        public string $extension,
        public int $size,
        public int $width,
        public int $height,
        public bool $animated,
    ) {}
}
