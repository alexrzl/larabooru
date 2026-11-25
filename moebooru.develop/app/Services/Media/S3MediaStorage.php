<?php

namespace App\Services\Media;

use App\Contracts\MediaStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Заготовка S3-хранилища (ADR-0005): контракт тот же, реализация — на Фазе 9.
 *
 * Абсолютного пути у удалённого диска нет, поэтому `absolutePath()` запрещён.
 */
final class S3MediaStorage implements MediaStorage
{
    public function __construct(private readonly string $diskName) {}

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName);
    }

    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    public function absolutePath(string $path): string
    {
        throw new RuntimeException('S3-хранилище не отдаёт абсолютный путь файла.');
    }

    public function url(string $path): string
    {
        // С20 пост-ревью 2026-11-23: обычный `url()` даёт постоянную ссылку,
        // которая обходит проверку доступа `/media/{path}`. Диск приватный,
        // поэтому отдаём подписанную ссылку с ограниченным сроком.
        return $this->disk()->temporaryUrl($path, now()->addMinutes(60));
    }
}
