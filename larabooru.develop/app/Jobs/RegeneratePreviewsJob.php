<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Services\ImageProcessing\ImageService;
use App\Services\ImageProcessing\VideoService;
use App\Services\Media\JobFailureReporter;
use App\Support\Media\MediaSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Перегенерация производных поста (TZ_DEVELOPER.md 3.2).
 *
 * Н8 пост-ревью 2026-11-23: job удалял `post_files` и коллекции ДО того, как
 * перегенерация удалась (падение оставляло пост без превью), не имел `failed()`,
 * обрабатывал видео как изображение и нигде не диспатчился.
 *
 * Теперь: копия оригинала → синхронный прогон обычного processing-job (он
 * upsert'ит `post_files` по `(post_id, type)`) → чистка осиротевших файлов и
 * лишних кадров ТОЛЬКО после успеха. Оригинал не трогается, при падении
 * `post_files` продолжает ссылаться на прежние файлы — они не удалены.
 *
 * B19: processing-job вызывается с `publish = false` — перегенерация не меняет
 * `status`/`visibility` поста, поэтому `flagged`/`deleted` не возвращаются в
 * ленту и `PostStatusChanged` не уходит. Старые строки `media` сам processing-job
 * убирает только после успешного чтения оригинала (см. `ProcessUploadedPostJob`):
 * до обработки здесь ничего не удаляется.
 */
#[Timeout(1800)]
final class RegeneratePreviewsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $postId)
    {
        // G4 ревью 2026-12-12: перегенерация превью — соединение `images`.
        $this->onConnection('images');
        $this->onQueue('images');
    }

    public function handle(ImageService $images, VideoService $videos): void
    {
        $post = Post::query()->findOrFail($this->postId);
        $disk = Storage::disk((string) config('media.disk', 'media'));

        $original = $post->files()->where('type', PostFile::TYPE_ORIGINAL)->first();

        if ($original === null || ! $disk->exists($original->path)) {
            return;
        }

        $tempPath = 'tmp/regenerate-'.$post->id.'-'.basename($original->path);
        $disk->copy($original->path, $tempPath);

        /** @var list<string> $oldPaths */
        $oldPaths = $post->files()->pluck('path')->all();

        try {
            $this->runProcessing($post, $tempPath, $images, $videos);
        } finally {
            if ($disk->exists($tempPath)) {
                $disk->delete($tempPath);
            }
        }

        $this->deleteOrphans($post, $disk, $oldPaths);
        $this->pruneFrames($post, $disk);
    }

    public function failed(?Throwable $exception): void
    {
        app(JobFailureReporter::class)->report(
            null,
            'RegeneratePreviewsJob (post '.$this->postId.')',
            $exception,
        );
    }

    private function runProcessing(Post $post, string $tempPath, ImageService $images, VideoService $videos): void
    {
        $isVideo = in_array(
            strtolower((string) pathinfo($tempPath, PATHINFO_EXTENSION)),
            MediaSettings::videoFormats(),
            true,
        );

        if ($isVideo) {
            // `publish = false`: производные пересобираем, но статус/видимость
            // поста не меняем — скрытый/удалённый пост остаётся скрытым (B19).
            (new ProcessUploadedVideoJob($post->id, $tempPath, [], null, null, false))->handle($videos);

            return;
        }

        (new ProcessUploadedPostJob($post->id, $tempPath, [], null, null, false))->handle($images);
    }

    /**
     * @param  list<string>  $oldPaths
     */
    private function deleteOrphans(Post $post, Filesystem $disk, array $oldPaths): void
    {
        $newPaths = $post->files()->pluck('path')->all();
        $orphans = array_values(array_diff($oldPaths, $newPaths));

        if ($orphans !== []) {
            $disk->delete($orphans);
        }
    }

    private function pruneFrames(Post $post, Filesystem $disk): void
    {
        $framesCount = (int) $post->getAttribute('frames_count');

        $stale = PostFrame::query()
            ->where('post_id', $post->id)
            ->where('frame_index', '>=', $framesCount)
            ->get();

        foreach ($stale as $frame) {
            if ($frame->file_path !== '') {
                $disk->delete($frame->file_path);
            }

            $frame->delete();
        }
    }
}
