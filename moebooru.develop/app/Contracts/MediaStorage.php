<?php

namespace App\Contracts;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * Хранилище медиа-файлов (TZ_DEVELOPER.md 3.3, ADR-0005).
 *
 * Реализация по умолчанию — локальный диск `media`; заготовка под S3 сохраняет
 * тот же контракт, чтобы замена хранилища не задевала доменный код.
 */
interface MediaStorage
{
    /**
     * Файловая система, на которой лежат файлы.
     */
    public function disk(): Filesystem;

    public function exists(string $path): bool;

    /**
     * Абсолютный путь на локальном диске (для обработки Imagick/FFMpeg).
     *
     * Для удалённых хранилищ не поддерживается.
     */
    public function absolutePath(string $path): string;

    /**
     * Публичный URL файла.
     */
    public function url(string $path): string;
}
