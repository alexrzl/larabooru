<?php

namespace App\Rules;

use App\Exceptions\VideoLimitExceededException;
use App\Support\Media\MediaType;
use App\Support\Media\VideoProbe;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Проверка видео по содержимому (TZ_DEVELOPER.md 3.1).
 *
 * Расширение — из `config/media.php`, MIME — по magic bytes, метаданные —
 * ffprobe (только заголовок, транскода нет).
 *
 * С18 пост-ревью 2026-11-23: раньше лимитов длительности и разрешения не было
 * вообще, и 500-МБ файл занимал очередь `video` до трёх часов. Теперь такой
 * файл отбивается 422 ещё в запросе, а не в очереди.
 */
final class VideoFileRule implements ValidationRule
{
    /** @var list<string> */
    private const MIMES = ['video/webm', 'video/mp4', 'video/x-matroska'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('Файл не загружен.');

            return;
        }

        // G7 ревью 2026-12-12: расширение — по содержимому, а не по имени.
        $extension = MediaType::extensionFor($value);

        if (! in_array($extension, (array) config('media.allowed.video_extensions', []), true)) {
            $fail('Недопустимое расширение видео.');

            return;
        }

        if (! in_array((string) $value->getMimeType(), self::MIMES, true)) {
            $fail('Файл не является видео.');

            return;
        }

        // Без ffprobe (например, урезанное окружение) лимиты не проверить —
        // не блокируем загрузку из-за отсутствия инструмента.
        if (! VideoProbe::available()) {
            return;
        }

        $data = VideoProbe::probe((string) $value->getRealPath());

        if ($data === null) {
            $fail('Файл повреждён или не является видео.');

            return;
        }

        $maxDuration = (int) config('media.video.max_duration', 900);

        if ($data->duration > $maxDuration) {
            $fail(VideoLimitExceededException::tooLong($data->duration, $maxDuration)->getMessage());

            return;
        }

        $maxDimension = (int) config('media.video.max_dimension', 4096);

        if (($data->width ?? 0) > $maxDimension || ($data->height ?? 0) > $maxDimension) {
            $fail(VideoLimitExceededException::tooLarge($data->width, $data->height, $maxDimension)->getMessage());
        }
    }
}
