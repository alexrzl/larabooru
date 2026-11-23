<?php

namespace App\Console\Commands;

use App\Contracts\MediaStorage;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Throwable;

/**
 * Чистка брошенных временных файлов загрузки (Д1, вектор 3 пост-ревью 2026-11-23).
 *
 * Загрузка кладёт файл в `tmp/<uuid>.<ext>`, а job обработки переносит его в
 * `originals/`. Если job упал или был прерван, файл остаётся на диске. Через
 * `/media/{path}` он больше не отдаётся (контроллер требует владельца), но место
 * занимает; команда удаляет такие файлы старше `media.temporary.ttl_hours`.
 *
 * Каталоги `tmp/`, опустевшие после чистки, удаляются; пустые каталоги, в которых
 * ничего не удалялось, остаются — их может создавать выполняющийся сейчас job.
 */
final class PruneTemporaryMedia extends Command
{
    protected $signature = 'media:prune-temporary
                            {--hours= : Возраст файлов в часах (по умолчанию media.temporary.ttl_hours)}';

    protected $description = 'Удалить брошенные временные файлы из tmp/ на медиа-диске';

    public function handle(MediaStorage $storage): int
    {
        $directory = (string) config('media.temporary.directory', 'tmp');
        $hours = max(1, (int) ($this->option('hours') ?? config('media.temporary.ttl_hours', 24)));
        $threshold = now()->subHours($hours)->getTimestamp();

        $disk = $storage->disk();

        if (! $disk->directoryExists($directory)) {
            $this->info("Каталог {$directory}/ отсутствует — чистить нечего.");

            return self::SUCCESS;
        }

        $deleted = 0;
        $emptied = [];

        foreach ($disk->allFiles($directory) as $file) {
            try {
                if ($disk->lastModified($file) >= $threshold) {
                    continue;
                }
            } catch (Throwable) {
                continue; // файл исчез между листингом и проверкой
            }

            if ($disk->delete($file)) {
                $deleted++;
                $emptied[dirname($file)] = true;
            }
        }

        $pruned = $this->pruneDirectories($disk, array_keys($emptied), $directory);

        $this->info("Удалено временных файлов: {$deleted}, каталогов: {$pruned}.");

        return self::SUCCESS;
    }

    /**
     * Убирает опустевшие подкаталоги, начиная с самых глубоких.
     *
     * @param  list<string>  $directories
     */
    private function pruneDirectories(Filesystem $disk, array $directories, string $root): int
    {
        $pruned = 0;

        usort(
            $directories,
            static fn (string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/'),
        );

        foreach ($directories as $directory) {
            if ($directory === $root || ! str_starts_with($directory, $root.'/')) {
                continue;
            }

            try {
                if (! $disk->directoryExists($directory) || $disk->allFiles($directory) !== []) {
                    continue; // остались свежие файлы — каталог ещё нужен
                }

                $disk->deleteDirectory($directory);
                $pruned++;
            } catch (Throwable) {
                continue;
            }
        }

        return $pruned;
    }
}
