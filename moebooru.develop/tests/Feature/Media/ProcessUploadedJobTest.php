<?php

use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Обработка загрузок (TZ_DEVELOPER.md 3.2, ADR-0019): job → Media Library → post_files.
 */
function mediaDiskPath(string $relative): string
{
    return Storage::disk((string) config('media.disk', 'media'))->path($relative);
}

function copyToMediaDisk(string $source, string $relative): void
{
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $disk->makeDirectory(dirname($relative));
    $disk->put($relative, (string) file_get_contents($source));
}

function makePng(int $width = 640, int $height = 480): string
{
    $path = sys_get_temp_dir().'/moebooru-job-'.uniqid().'.png';
    app(ImageManager::class)->createImage($width, $height)->fill('#3366ff')->encodeUsingFormat(Format::PNG)->save($path);

    return $path;
}

test('image job fills post, writes artifacts and removes temp file', function () {
    $post = Post::factory()->pending()->create();
    $source = makePng();
    $tempPath = 'tmp/job-'.uniqid().'.png';

    copyToMediaDisk($source, $tempPath);

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, ['1girl', 'solo']);

    $post->refresh();
    $disk = Storage::disk((string) config('media.disk', 'media'));

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->width)->toBe(640)
        ->and($post->height)->toBe(480)
        ->and($post->tags_string)->toBe('1girl solo')
        ->and($disk->exists($tempPath))->toBeFalse()
        ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeTrue()
        ->and($post->getMedia('original'))->toHaveCount(1);

    $original = $post->files()->where('type', PostFile::TYPE_ORIGINAL)->first();
    expect($original->path)->toStartWith('originals/')
        ->and($disk->exists($original->path))->toBeTrue();

    // У PNG конверсии preview/sample тоже генерируются
    expect($post->files()->where('type', PostFile::TYPE_PREVIEW)->exists())->toBeTrue();

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});

test('animated gif is split into post frames', function () {
    $path = sys_get_temp_dir().'/moebooru-anim-'.uniqid().'.gif';
    $gif = new Imagick;

    foreach ([1, 2, 3] as $index) {
        $frame = new Imagick;
        $frame->newImage(48, 32, new ImagickPixel('rgb(40, 120, 200)'));
        $frame->setImageDelay(10);
        $gif->addImage($frame);
    }

    $gif->setImageFormat('gif');
    $gif->writeImages($path, true);

    $post = Post::factory()->pending()->create();
    $tempPath = 'tmp/anim-'.uniqid().'.gif';
    copyToMediaDisk($path, $tempPath);

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->frames_count)->toBe(3)
        ->and(PostFrame::query()->where('post_id', $post->id)->count())->toBe(3)
        ->and($post->getMedia('frames'))->toHaveCount(3);

    $post->clearMediaCollection('original');
    $post->clearMediaCollection('frames');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($path);
});

test('video job writes original, preview and webm sample', function () {
    $ffmpeg = (string) config('laravel-ffmpeg.ffmpeg.binaries');

    if (! is_file($ffmpeg) && ! is_executable($ffmpeg)) {
        $this->markTestSkipped('FFmpeg не найден: '.$ffmpeg);
    }

    $source = sys_get_temp_dir().'/moebooru-video-'.uniqid().'.mp4';
    $command = sprintf(
        '%s -y -f lavfi -i testsrc=size=160x120:rate=10:duration=1 -pix_fmt yuv420p %s',
        escapeshellarg($ffmpeg),
        escapeshellarg($source),
    );
    exec($command, $output, $exitCode);

    if ($exitCode !== 0 || ! is_file($source)) {
        $this->markTestSkipped('Не удалось сгенерировать тестовое видео.');
    }

    $post = Post::factory()->pending()->create();
    $tempPath = 'tmp/video-'.uniqid().'.mp4';
    copyToMediaDisk($source, $tempPath);

    ProcessUploadedVideoJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeTrue()
        ->and($post->files()->where('type', PostFile::TYPE_PREVIEW)->exists())->toBeTrue()
        ->and($post->files()->where('type', PostFile::TYPE_SAMPLE)->exists())->toBeTrue();

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});
