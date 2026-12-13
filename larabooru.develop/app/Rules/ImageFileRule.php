<?php

namespace App\Rules;

use App\Support\Media\MediaType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Проверка изображения по содержимому (TZ_DEVELOPER.md 3.1).
 *
 * Проверяет расширение (из `config/media.php`), MIME по magic bytes (`ext-fileinfo`)
 * и размеры из заголовка файла (`getimagesize`, без полного декодирования).
 *
 * С16 пост-ревью 2026-11-23: раньше здесь вызывался `ImageManager::decodePath()`,
 * то есть «декомпрессионная бомба» декодировалась прямо в HTTP-запросе FPM
 * (`memory_limit=1024M` не спасал). Теперь глубокое декодирование делает job
 * (`ProcessUploadedPostJob`), а Imagick ограничен `policy.xml`; запрос проверяет
 * только заголовок и потолок стороны, чтобы отсечь заведомо неприемлемое дешёво.
 *
 * Битый, но валидный по заголовку файл пройдёт валидацию и уронит job с понятной
 * ошибкой — пост останется `pending`. Это осознанный размен: CPU-работа уходит
 * из FPM в очередь, где её видно в Horizon.
 */
final class ImageFileRule implements ValidationRule
{
    /** @var list<string> */
    private const MIMES = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'image/heic', 'image/heif',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            $fail('Файл не загружен.');

            return;
        }

        // G7 ревью 2026-12-12: расширение — по содержимому (как обработка),
        // имя файла от клиента может не совпадать (PNG с именем `.mp4`).
        $extension = MediaType::extensionFor($value);

        if (! in_array($extension, (array) config('media.allowed.image_extensions', []), true)) {
            $fail('Недопустимое расширение изображения.');

            return;
        }

        if (! in_array((string) $value->getMimeType(), self::MIMES, true)) {
            $fail('Файл не является изображением.');

            return;
        }

        $info = @getimagesize((string) $value->getRealPath());

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            $fail('Файл повреждён или не является изображением.');

            return;
        }

        $maxDimension = (int) config('media.limits.image_max_dimension', 16_384);

        if ($info[0] > $maxDimension || $info[1] > $maxDimension) {
            $fail('Слишком большое изображение: максимум '.$maxDimension.' px по стороне.');
        }
    }
}
