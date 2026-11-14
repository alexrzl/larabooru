<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Проверка видео по содержимому (TZ_DEVELOPER.md 3.1).
 *
 * Расширение — из `config/media.php`, MIME — по magic bytes. Глубокая проверка
 * (ffprobe) выполняется в `VideoService::process()` внутри job: битый файл
 * уронит задачу с понятной ошибкой, а не запрос пользователя.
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

        $extension = strtolower($value->getClientOriginalExtension());

        if (! in_array($extension, (array) config('media.allowed.video_extensions', []), true)) {
            $fail('Недопустимое расширение видео.');

            return;
        }

        if (! in_array((string) $value->getMimeType(), self::MIMES, true)) {
            $fail('Файл не является видео.');
        }
    }
}
