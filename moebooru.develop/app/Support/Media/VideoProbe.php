<?php

namespace App\Support\Media;

use App\DTO\VideoData;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Метаданные видео через ffprobe (С18 пост-ревью 2026-11-23).
 *
 * Нужен валидации (`VideoFileRule`): `UploadedFile` лежит в системном temp, а не
 * на диске `media`, поэтому `LaravelFFMpeg::fromDisk()` к нему не применим.
 * ffprobe только читает заголовок — это на порядки дешевле транскода, поэтому
 * допустимо в HTTP-запросе.
 */
final class VideoProbe
{
    public static function available(): bool
    {
        return is_file(self::binary());
    }

    public static function probe(string $absolutePath): ?VideoData
    {
        if (! self::available()) {
            return null;
        }

        $process = new Process([
            self::binary(),
            '-v', 'error',
            '-print_format', 'json',
            '-show_format',
            '-show_streams',
            $absolutePath,
        ]);

        try {
            $process->setTimeout(30)->run();
        } catch (ProcessTimedOutException) {
            return null;
        }

        if (! $process->isSuccessful()) {
            return null;
        }

        $payload = json_decode($process->getOutput(), true);

        if (! is_array($payload)) {
            return null;
        }

        $stream = null;

        foreach ((array) ($payload['streams'] ?? []) as $candidate) {
            if (is_array($candidate) && ($candidate['codec_type'] ?? null) === 'video') {
                $stream = $candidate;

                break;
            }
        }

        $format = is_array($payload['format'] ?? null) ? $payload['format'] : [];
        $duration = $format['duration'] ?? null;

        return new VideoData(
            duration: is_numeric($duration) ? (int) round((float) $duration) : 0,
            width: isset($stream['width']) ? (int) $stream['width'] : null,
            height: isset($stream['height']) ? (int) $stream['height'] : null,
            bitrate: isset($format['bit_rate']) ? (int) $format['bit_rate'] : null,
        );
    }

    private static function binary(): string
    {
        return (string) config('laravel-ffmpeg.ffprobe.binaries', '/usr/bin/ffprobe');
    }
}
