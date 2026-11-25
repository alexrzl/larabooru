<?php

namespace App\Services\ImageProcessing;

use App\DTO\VideoData;
use App\Exceptions\VideoLimitExceededException;
use App\Services\ImageProcessing\Formats\WebmVp9Format;
use ProtoneMedia\LaravelFFMpeg\FFMpeg\ImageFormat;
use ProtoneMedia\LaravelFFMpeg\Support\FFMpeg;

/**
 * Обработка видео (TZ_DEVELOPER.md 3.1, 1.4.3; ADR-0008).
 *
 * Оригинал хранит Media Library; thumbnail (кадр-обложка) и WebM-транскод
 * генерирует этот сервис (в очереди `video`, см. ProcessUploadedVideoJob).
 */
final class VideoService
{
    public function __construct(private readonly string $disk = 'media') {}

    public function process(string $path): VideoData
    {
        $media = FFMpeg::fromDisk($this->disk)->open($path);
        $video = $media->getVideoStream();

        $data = new VideoData(
            duration: (int) $media->getDurationInSeconds(),
            width: $video?->get('width') !== null ? (int) $video->get('width') : null,
            height: $video?->get('height') !== null ? (int) $video->get('height') : null,
            bitrate: $video?->get('bit_rate') !== null ? (int) $video->get('bit_rate') : null,
        );

        // С18 пост-ревью 2026-11-23: страховка на уровне сервиса — даже если
        // валидация запроса обойдена (API, прямой dispatch), ffmpeg не запустится.
        $this->assertWithinLimits($data);

        return $data;
    }

    /**
     * @throws VideoLimitExceededException
     */
    private function assertWithinLimits(VideoData $data): void
    {
        $maxDuration = (int) config('media.video.max_duration', 900);

        if ($data->duration > $maxDuration) {
            throw VideoLimitExceededException::tooLong($data->duration, $maxDuration);
        }

        $maxDimension = (int) config('media.video.max_dimension', 4096);

        if (($data->width ?? 0) > $maxDimension || ($data->height ?? 0) > $maxDimension) {
            throw VideoLimitExceededException::tooLarge($data->width, $data->height, $maxDimension);
        }
    }

    /**
     * Кадр-обложка (1-я секунда) в JPEG на диск `media`.
     */
    public function generateThumbnail(string $path, string $targetPath, float $atSecond = 1.0): void
    {
        FFMpeg::fromDisk($this->disk)
            ->open($path)
            ->getFrameFromSeconds($atSecond)
            ->export()
            ->inFormat(new ImageFormat)
            ->toDisk($this->disk)
            ->save($targetPath);
    }

    /**
     * WebM-транскод (VP9, 720p, CRF 32, без звука) на диск `media`.
     */
    public function transcodeToWebm(string $path, string $targetPath): void
    {
        FFMpeg::fromDisk($this->disk)
            ->open($path)
            ->export()
            ->inFormat(new WebmVp9Format)
            ->toDisk($this->disk)
            ->save($targetPath);
    }
}
