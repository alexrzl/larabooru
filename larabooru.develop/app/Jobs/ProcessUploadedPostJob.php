<?php

namespace App\Jobs;

use App\Actions\Posts\UpdatePostTagsAction;
use App\Jobs\Concerns\WritesPostFiles;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Services\ImageProcessing\ImageService;
use App\Services\Media\JobFailureReporter;
use App\Support\Media\MediaSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Imagick;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Обработка загруженного изображения/анимации (TZ_DEVELOPER.md 3.2).
 *
 * ImageService → оригинал в Media Library (+ конверсии preview/sample) → `post_files`
 * → поля поста → кадры анимации в `post_frames` (ADR-0019).
 *
 * По умолчанию job публикует пост (`status = active` + возврат visibility), но
 * с `publish = false` используется как «пересобрать производные» для
 * `RegeneratePreviewsJob`: статус и видимость остаются прежними (B19).
 */
#[Tries(3)]
#[MaxExceptions(3)]
#[Backoff([10, 30, 60])]
final class ProcessUploadedPostJob implements ShouldQueue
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
        // G4 ревью 2026-12-12: Imagick — на соединении `images` (retry 660 с),
        // чтобы Redis не дублировал выполняющуюся джобу.
        $this->onConnection('images');
        $this->onQueue('images');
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

    public function handle(ImageService $images): void
    {
        $disk = Storage::disk($this->mediaDisk());
        $post = Post::query()->findOrFail($this->postId);

        // Повторная доставка уже обработанного поста не должна плодить медиа:
        // файлы на месте — только подчищаем брошенный temp (best-effort). Проверяем
        // ЛЮБЫЕ `post_files`, а не только `original`: при выключенном «сохранять
        // оригинал» после успеха остаются preview/sample, а temp уже удалён —
        // иначе редоливери снова ушёл бы в обработку и `failed()` снёс живой пост.
        if ($this->publish
            && $post->status === Post::STATUS_ACTIVE
            && $post->files()->exists()) {
            $this->deleteTempBestEffort($disk);

            return;
        }

        $absolutePath = $disk->path($this->tempPath);

        $data = $images->process(new UploadedFile($absolutePath, basename($absolutePath), null, null, true));

        // MD5 не перезаписываем: он записан при загрузке по содержимому файла и
        // служит ключом дедупликации. Temp-файл — та же побайтовая копия, поэтому
        // повторный `md5_file` ничего не меняет, а `UPDATE` уникального индекса —
        // лишний путь к нарушению уникальности (A2 ревью 2026-12-12).
        $post->update([
            'file_size' => $data->size,
            'width' => $data->width,
            'height' => $data->height,
        ]);

        // Теги — только через единую точку (`aliases`, `implications`, порядок
        // ADR-0010, `post_tag` + история). Прямая запись `tags_array` запрещена.
        if ($this->tags !== [] && $post->user !== null) {
            app(UpdatePostTagsAction::class)->execute($post->user, $post, $this->tags);
        }

        // B19: старые строки `media` (повторная обработка/перегенерация) убираем
        // здесь — после успешного чтения оригинала, но ДО `addMedia()`. Позже
        // нельзя: коллекция `original` объявлена `singleFile()`, и Media Library
        // сама удалит прежнюю строку вместе с файлами, а пути `previews/{md5}` у
        // старой и новой строк совпадают — постмодельное удаление снесло бы уже
        // сгенерированные превью. Query-builder событий модели не вызывает,
        // поэтому файлы остаются на диске и `post_files` продолжает на них
        // ссылаться, если обработка упадёт после этой точки.
        $post->media()->whereIn('collection_name', ['original', 'frames'])->delete();

        // Дубликат по MD5 отсекается уникальным индексом `posts.md5`
        // (DuplicatePostException — CreatePostAction, Фаза 6), поэтому здесь
        // просто сохраняем оригинал и конверсии.
        //
        // `preservingOriginal()` — ключ к идемпотентности (A2 ревью 2026-12-12):
        // без него Media Library удаляет temp-источник сразу после копирования,
        // и любой сбой дальше по конвейеру делал ретраи `#[Tries(3)]` бесполезными.
        $media = $post->addMedia($absolutePath)
            ->preservingOriginal()
            ->usingFileName($post->md5.'.'.$post->file_ext)
            ->toMediaCollection('original');

        $this->stripConversions($media);

        $this->writeFileRow($post, PostFile::TYPE_ORIGINAL, $media->getPathRelativeToRoot(), $data->width, $data->height, $data->crc32);

        // PNG: дополнительно JPG полного размера — пункт «Скачать увеличенную
        // версию» (согласовано 2026-11-27, фон белый).
        if (in_array($post->file_ext, MediaSettings::fullFormats(), true)) {
            $this->writeOriginalJpg($post, $images, (string) $media->getPathRelativeToRoot());
        }

        if ($data->animated) {
            // У анимированных постов конверсий Media Library нет вообще
            // (см. `Post::registerMediaConversions`) — производные пишем сами.
            // Источник — копия внутри Media Library (temp сохранён до конца
            // обработки благодаря `preservingOriginal()`).
            $this->writeAnimatedDerivatives($post, (string) $post->md5, $images, $media->getPath());
        } else {
            $this->writeConversionRows($post, $media, [PostFile::TYPE_PREVIEW, PostFile::TYPE_SAMPLE]);
        }

        $this->writeFrames($post, $media, $images, $data->animated);

        // Настройка «сохранять оригинал» (админка → «Медиа»). Только на публикации:
        // перегенерация (`publish = false`) читает оригинал как источник и не
        // должна его удалять (риск найден Pro-ревью 2026-12-12).
        if ($this->publish && ! MediaSettings::keepOriginalImages()) {
            $post->files()
                ->whereIn('type', [PostFile::TYPE_ORIGINAL, PostFile::TYPE_ORIGINAL_JPG])
                ->delete();
            $post->clearMediaCollection('original');
        }

        // Статус меняем последним: `PostStatusChanged` уходит в UI только когда
        // файлы уже записаны, иначе страница перезагружала props с пустым `files`
        // и картинка не появлялась без ручного F5 (баг 2026-11-28).
        //
        // При `publish = false` (перегенерация превью) статус и видимость не
        // трогаем: `flagged`/`deleted` пост не должен вернуться в ленту (B19).
        if ($this->publish) {
            $post->update([
                'status' => Post::STATUS_ACTIVE,
                ...$this->restoredVisibility($post),
            ]);
        }

        // Temp удаляем только в самом конце обработки: любой сбой выше оставляет
        // файл для ретрая, а финальный `failed()` чистит его сам.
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

    /**
     * JPG полного размера рядом с PNG-оригиналом (`originals/{md5}/{md5}.jpg`).
     */
    private function writeOriginalJpg(Post $post, ImageService $images, string $originalRelativePath): void
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->mediaDisk());

        $directory = dirname($originalRelativePath);
        $basename = pathinfo($originalRelativePath, PATHINFO_FILENAME);
        $targetPath = $directory.'/'.$basename.'.jpg';

        $disk->makeDirectory($directory);
        $images->generateOriginalJpg($disk->path($originalRelativePath), $disk->path($targetPath), MediaSettings::fullQuality());

        $this->writeFileRow($post, PostFile::TYPE_ORIGINAL_JPG, $targetPath);
    }

    /**
     * Производные для анимированного источника (GIF/WebP): превью — первый кадр,
     * sample — анимация с ограничением кадров и размера.
     *
     * Конверсии Media Library для анимированных постов не создаются (см.
     * `Post::registerMediaConversions`), поэтому файлы пишем сами в тот же
     * каталог `previews/{md5}/` и сразу заводим строки `post_files`.
     */
    private function writeAnimatedDerivatives(Post $post, string $md5, ImageService $images, string $sourcePath): void
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($this->mediaDisk());

        $directory = 'previews/'.$md5;
        $previewPath = $directory.'/'.$md5.'-preview.webp';
        $samplePath = $directory.'/'.$md5.'-sample.webp';

        $disk->makeDirectory($directory);

        $images->generateStaticPreview($sourcePath, $disk->path($previewPath), MediaSettings::previewSize());
        $images->generateAnimatedSample($sourcePath, $disk->path($samplePath));

        $this->writeFileRow($post, PostFile::TYPE_PREVIEW, $previewPath);
        $this->writeFileRow($post, PostFile::TYPE_SAMPLE, $samplePath);
    }

    public function failed(?Throwable $exception): void
    {
        $this->releaseFailedPost();

        app(JobFailureReporter::class)->report(
            $this->jobTaskId,
            'ProcessUploadedPostJob (post '.$this->postId.')',
            $exception,
        );
    }

    /**
     * A2 ревью 2026-12-12: после исчерпания ретраев пост не должен «висеть»
     * `pending`+`unlisted` и занимать MD5. Явный статус `failed` + `md5 = null`
     * (nullable, ADR-0026) освобождают слот — тот же файл можно загрузить снова.
     */
    private function releaseFailedPost(): void
    {
        $disk = Storage::disk($this->mediaDisk());
        $post = Post::query()->find($this->postId);

        if ($post !== null) {
            // Файлы производных (preview/sample/кадры) часто пишутся напрямую
            // на диск мимо Media Library — удаляем по `post_files`, иначе они
            // останутся сиротами до `media:prune-orphans`.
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
            $post->clearMediaCollection('frames');
            $post->files()->delete();
            $post->update([
                'status' => Post::STATUS_FAILED,
                'md5' => null,
            ]);
        }

        $this->deleteTempBestEffort($disk);
    }

    /**
     * Н9 пост-ревью 2026-11-23: конверсии генерирует сам Media Library, он не
     * знает про `strip` из `config/intervention-image.php`, а `IMAGE_DRIVER=imagick`
     * сохраняет профили. Так как конверсии объявлены `nonQueued()` (см.
     * `Post::registerMediaConversions`), к этому моменту файлы уже на диске —
     * снимаем профили точечно и перезаписываем в том же формате. Оригинал
     * (файл пользователя) не трогаем — решение владельца 2026-11-25.
     */
    private function stripConversions(Media $media): void
    {
        foreach ($media->getGeneratedConversions() as $conversion => $generated) {
            if (! $generated) {
                continue;
            }

            $path = $media->getPath((string) $conversion);

            if (! is_file($path)) {
                continue;
            }

            $image = new Imagick($path);
            $image->setImageCompressionQuality(90);
            $image->stripImage();
            $image->writeImage($path);
            $image->clear();
        }
    }

    private function writeFrames(Post $post, Media $media, ImageService $images, bool $animated): void
    {
        if (! $animated) {
            return;
        }

        $disk = Storage::disk($this->mediaDisk());

        $directory = $disk->path('tmp/frames-'.$post->id);
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $files = $images->extractFrames($disk->path($media->getPathRelativeToRoot()), $directory);

        // Старые кадры удаляем только после успешного извлечения новых: падение
        // `extractFrames` больше не оставляет пост без кадров (B19).
        $post->clearMediaCollection('frames');
        $post->update(['frames_count' => count($files)]);

        foreach ($files as $index => $absolute) {
            $frameMedia = $post->addMedia($absolute)
                ->usingFileName($index.'.webp')
                ->toMediaCollection('frames');

            PostFrame::query()->updateOrCreate(
                ['post_id' => $post->id, 'frame_index' => $index],
                [
                    'is_active' => true,
                    'file_path' => $frameMedia->getPathRelativeToRoot(),
                ],
            );
        }

        foreach (glob($directory.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($directory);
    }
}
