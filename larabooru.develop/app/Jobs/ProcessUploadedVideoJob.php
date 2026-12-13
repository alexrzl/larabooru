<?php

namespace App\Jobs;

use App\Actions\Posts\UpdatePostTagsAction;
use App\Jobs\Concerns\WritesPostFiles;
use App\Models\Post;
use App\Models\PostFile;
use App\Services\ImageProcessing\VideoService;
use App\Services\Media\JobFailureReporter;
use App\Support\Media\MediaSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Обработка загруженного видео (TZ_DEVELOPER.md 3.2, ADR-0008).
 *
 * VideoService → оригинал в Media Library → thumbnail (preview) и WebM-транскод (sample)
 * → `post_files` → поля поста.
 */
#[Tries(3)]
#[MaxExceptions(3)]
#[Backoff([30, 60, 120])]
#[Timeout(1800)]
final class ProcessUploadedVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, WritesPostFiles;

    /**
     * @param  list<string>  $tags
     */
    public function __construct(
        public readonly int $postId,
        public readonly string $tempPath,
        public readonly array $tags = [],
        public readonly ?int $jobTaskId = null,
        /** Видимость, которую нужно вернуть после обработки (public -> unlisted на время). */
        public readonly ?string $visibility = null,
        /**
         * Публиковать ли пост после обработки. `false` — только пересобрать
         * производные, не трогая `status`/`visibility` (перегенерация превью
         * не должна возвращать в ленту `flagged`/`deleted` пост, B19).
         */
        public readonly bool $publish = true,
    ) {
        // G4 ревью 2026-12-12: видео — на соединении `long` (retry_after 1860),
        // чтобы Redis не возвращал выполняющуюся джобу в очередь.
        $this->onConnection('long');
        $this->onQueue('video');
    }

    /**
     * Возврат видимости после обработки: если пользователь выбрал `public`,
     * пост лежал в `unlisted` и его не переключили вручную — публикуем.
     *
     * @return array<string, string>
     */
    private function restoredVisibility(Post $post): array
    {
        if ($this->visibility === null || $post->visibility !== Post::VISIBILITY_UNLISTED) {
            return [];
        }

        return ['visibility' => $this->visibility];
    }

    public function handle(VideoService $videos): void
    {
        $disk = Storage::disk($this->mediaDisk());
        $post = Post::query()->findOrFail($this->postId);

        // Повторная доставка уже обработанного поста не должна плодить медиа:
        // файлы на месте — только подчищаем брошенный temp (best-effort). Проверяем
        // ЛЮБЫЕ `post_files`, а не только `original`: при выключенном «сохранять
        // оригинал» после успеха остаются preview/sample, а temp уже удалён.
        if ($this->publish
            && $post->status === Post::STATUS_ACTIVE
            && $post->files()->exists()) {
            $this->deleteTempBestEffort($disk);

            return;
        }

        $data = $videos->process($this->tempPath);

        // MD5 не перезаписываем: он записан при загрузке по содержимому файла и
        // служит ключом дедупликации (A2 ревью 2026-12-12).
        $post->update([
            'file_size' => (int) $disk->size($this->tempPath),
            'width' => $data->width ?? 0,
            'height' => $data->height ?? 0,
        ]);

        // Теги — только через единую точку (`UpdatePostTagsAction`).
        if ($this->tags !== [] && $post->user !== null) {
            app(UpdatePostTagsAction::class)->execute($post->user, $post, $this->tags);
        }

        // B19: старые строки `media` убираем после успешного чтения оригинала,
        // но ДО `addMedia()`: `original` — `singleFile()`, и Media Library сама
        // удалит прежнюю строку вместе с файлами. Query-builder файлы не
        // трогает, поэтому `post_files` остаётся рабочим при падении дальше.
        $post->media()->whereIn('collection_name', ['original'])->delete();

        // `preservingOriginal()` — temp живёт до конца обработки, поэтому ретраи
        // `#[Tries(3)]` не падают на отсутствующем файле (A2 ревью 2026-12-12).
        $media = $post->addMedia($disk->path($this->tempPath))
            ->preservingOriginal()
            ->usingFileName($post->md5.'.'.$post->file_ext)
            ->toMediaCollection('original');

        $this->writeFileRow($post, PostFile::TYPE_ORIGINAL, $media->getPathRelativeToRoot(), $data->width, $data->height);

        // Кадр-обложка и WebM-транскод (на диске `media`).
        $previewPath = 'previews/'.$post->md5.'/'.$post->md5.'-preview.jpg';
        $samplePath = 'samples/'.$post->md5.'/'.$post->md5.'-sample.webm';

        $atSecond = $data->duration > 1 ? 1.0 : max(0.0, $data->duration / 2);
        $videos->generateThumbnail($media->getPathRelativeToRoot(), $previewPath, $atSecond);
        $this->writeFileRow($post, PostFile::TYPE_PREVIEW, $previewPath);

        $videos->transcodeToWebm($media->getPathRelativeToRoot(), $samplePath);
        $this->writeFileRow($post, PostFile::TYPE_SAMPLE, $samplePath);

        // Настройка «сохранять оригинал» — только на публикации: перегенерация
        // (`publish = false`) читает оригинал как источник (риск Pro-ревью).
        if ($this->publish && ! MediaSettings::keepOriginalVideos()) {
            $post->files()->where('type', PostFile::TYPE_ORIGINAL)->delete();
            $post->clearMediaCollection('original');
        }

        // Статус — последним, чтобы `PostStatusChanged` приходил в UI уже с файлами.
        // При `publish = false` (перегенерация превью) статус и видимость не
        // трогаем: `flagged`/`deleted` пост не должен вернуться в ленту (B19).
        if ($this->publish) {
            $post->update([
                'status' => Post::STATUS_ACTIVE,
                ...$this->restoredVisibility($post),
            ]);
        }

        // Temp удаляем только в самом конце: любой сбой выше оставляет файл для
        // ретрая, а финальный `failed()` чистит его сам.
        $this->deleteTempBestEffort($disk);
    }

    /**
     * Best-effort удаление temp-файла: успешная обработка не должна падать из-за
     * чистки, а повторный вызов (guard/`failed()`) безопасен.
     */
    private function deleteTempBestEffort(FilesystemAdapter $disk): void
    {
        try {
            if ($disk->exists($this->tempPath)) {
                $disk->delete($this->tempPath);
            }
        } catch (Throwable) {
            // Чистка tmp — не повод валить пост: файл подберёт `media:prune-temporary`.
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->releaseFailedPost();

        app(JobFailureReporter::class)->report(
            $this->jobTaskId,
            'ProcessUploadedVideoJob (post '.$this->postId.')',
            $exception,
        );
    }

    /**
     * A2 ревью 2026-12-12: явный статус `failed` + `md5 = null` освобождают
     * уникальный слот — тот же файл можно загрузить снова (ADR-0026).
     */
    private function releaseFailedPost(): void
    {
        $disk = Storage::disk($this->mediaDisk());
        $post = Post::query()->find($this->postId);

        if ($post !== null) {
            // Обложка и WebM-транскод пишутся напрямую на диск мимо Media
            // Library — удаляем по `post_files`, чтобы не оставлять сирот.
            foreach ($post->files()->pluck('path')->all() as $path) {
                if (is_string($path) && $path !== '') {
                    try {
                        $disk->delete($path);
                    } catch (Throwable) {
                        // Сирота на диске не должна мешать освободить слот.
                    }
                }
            }

            $post->clearMediaCollection('original');
            $post->files()->delete();
            $post->update([
                'status' => Post::STATUS_FAILED,
                'md5' => null,
            ]);
        }

        $this->deleteTempBestEffort($disk);
    }
}
