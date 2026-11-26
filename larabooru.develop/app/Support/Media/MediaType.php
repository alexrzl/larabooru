<?php

namespace App\Support\Media;

use Illuminate\Http\UploadedFile;

/**
 * Тип загруженного файла по содержимому, а не по имени от клиента
 * (Д5/С23 пост-ревью 2026-11-23).
 *
 * Расширение определяет имя временного файла, выбор обработчика (`images`/`video`)
 * и `posts.file_ext`, поэтому брать его из `getClientOriginalExtension()` нельзя:
 * содержимое может не совпадать с именем (реальный PNG с именем `.jpg` уезжал в
 * обработку как JPEG и получал `file_ext = 'jpg'`).
 */
final class MediaType
{
    /**
     * Расширение по определённому MIME. Если MIME не отображён в `config/media.php`,
     * возвращается расширение из имени — валидация (`StorePostRequest`) уже проверила,
     * что оно в белом списке, а содержимое соответствует категории (образ/видео).
     */
    public static function extensionFor(UploadedFile $file): string
    {
        $mime = mb_strtolower((string) $file->getMimeType());

        /** @var array<string, string> $map */
        $map = (array) config('media.mime_extensions', []);

        return $map[$mime] ?? mb_strtolower($file->getClientOriginalExtension());
    }
}
