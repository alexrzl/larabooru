<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Проверка изображения по содержимому (TZ_DEVELOPER.md 3.1).
 *
 * Проверяет расширение (из `config/media.php`), MIME по magic bytes (`ext-fileinfo`)
 * и реальное декодирование файла драйвером Imagick.
 */
final class ImageFileRule implements ValidationRule
{
    /** @var list<string> */
    private const MIMES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/heic', 'image/heif',
    ];

    public function __construct(private readonly ImageManager $manager) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('Файл не загружен.');

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());

        if (! in_array($extension, (array) config('media.allowed.image_extensions', []), true)) {
            $fail('Недопустимое расширение изображения.');

            return;
        }

        if (! in_array((string) $value->getMimeType(), self::MIMES, true)) {
            $fail('Файл не является изображением.');

            return;
        }

        try {
            $this->manager->decodePath((string) $value->getRealPath())->width();
        } catch (Throwable) {
            $fail('Файл повреждён или не является изображением.');
        }
    }
}
