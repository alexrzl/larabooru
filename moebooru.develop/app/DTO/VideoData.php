<?php

namespace App\DTO;

/**
 * Метаданные видео после обработки (TZ_DEVELOPER.md 3.1, 1.4.3).
 */
final readonly class VideoData
{
    public function __construct(
        public int $duration,
        public ?int $width,
        public ?int $height,
        public ?int $bitrate,
    ) {}
}
