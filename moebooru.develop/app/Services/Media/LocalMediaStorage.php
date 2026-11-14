<?php

namespace App\Services\Media;

use App\Contracts\MediaStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Локальный диск `media` (ADR-0005, по умолчанию).
 */
final class LocalMediaStorage implements MediaStorage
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
        $root = $this->disk()->path('');

        return rtrim($root, '/\\').'/'.ltrim($path, '/');
    }

    public function url(string $path): string
    {
        return route('media.show', ['path' => $path]);
    }
}
