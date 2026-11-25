<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Видео не проходит лимиты длительности/разрешения (С18 пост-ревью 2026-11-23).
 *
 * Бросается ДО запуска ffmpeg: в валидации (`VideoFileRule`) превращается в 422,
 * в очереди — в падение задачи с понятным сообщением (пост остаётся `pending`),
 * вместо трёхчасового транскода, который голодает очередь `video`.
 */
final class VideoLimitExceededException extends RuntimeException
{
    public static function tooLong(int $duration, int $max): self
    {
        return new self("Видео слишком длинное: {$duration} с при максимуме {$max} с.");
    }

    public static function tooLarge(?int $width, ?int $height, int $max): self
    {
        $actual = ($width ?? 0).'×'.($height ?? 0);

        return new self("Видео слишком большое: {$actual} px при максимуме {$max} px по стороне.");
    }
}
