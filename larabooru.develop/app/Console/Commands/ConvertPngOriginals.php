<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\PostFile;
use App\Services\ImageProcessing\ImageService;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;

/**
 * Разовая конвертация существующих PNG-оригиналов в JPG полного размера.
 *
 * Нужна, чтобы у постов, загруженных до появления `original_jpg`, работал
 * пункт «Скачать увеличенную версию» (согласовано 2026-11-27).
 */
final class ConvertPngOriginals extends Command
{
    protected $signature = 'media:png-to-jpg {--force : Перегенерировать даже при наличии JPG}';

    protected $description = 'Создать JPG полного размера для PNG-оригиналов постов';

    public function handle(ImageService $images): int
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk((string) config('media.disk', 'media'));

        $created = 0;
        $skipped = 0;
        $failed = 0;

        Post::query()
            ->where('file_ext', 'png')
            ->with('files')
            ->chunkById(50, function ($posts) use ($images, $disk, &$created, &$skipped, &$failed): void {
                foreach ($posts as $post) {
                    $original = $post->files->firstWhere('type', PostFile::TYPE_ORIGINAL);
                    $existing = $post->files->firstWhere('type', PostFile::TYPE_ORIGINAL_JPG);

                    if (! $original instanceof PostFile) {
                        $skipped++;

                        continue;
                    }

                    if ($existing instanceof PostFile && ! $this->option('force')) {
                        $skipped++;

                        continue;
                    }

                    $source = $disk->path($original->path);
                    $targetPath = dirname($original->path).'/'.pathinfo($original->path, PATHINFO_FILENAME).'.jpg';

                    if (! $disk->exists($original->path)) {
                        $failed++;

                        continue;
                    }

                    try {
                        $disk->makeDirectory(dirname($targetPath));
                        $images->generateOriginalJpg($source, $disk->path($targetPath));

                        if ($existing instanceof PostFile) {
                            $existing->update([
                                'path' => $targetPath,
                                'size' => (int) $disk->size($targetPath),
                            ]);
                        } else {
                            PostFile::query()->create([
                                'post_id' => $post->getKey(),
                                'type' => PostFile::TYPE_ORIGINAL_JPG,
                                'disk' => (string) config('media.disk', 'media'),
                                'path' => $targetPath,
                                'width' => $post->width,
                                'height' => $post->height,
                                'size' => (int) $disk->size($targetPath),
                                'created_at' => now(),
                            ]);
                        }

                        $created++;
                    } catch (\Throwable $e) {
                        $failed++;
                        $this->warn("Пост {$post->ulid}: {$e->getMessage()}");
                    }
                }
            });

        $this->info("Создано JPG: {$created}, пропущено: {$skipped}, ошибок: {$failed}");

        return self::SUCCESS;
    }
}
