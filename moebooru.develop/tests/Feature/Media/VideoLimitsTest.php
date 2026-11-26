<?php

use App\Exceptions\VideoLimitExceededException;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use App\Models\PostFile;
use App\Rules\VideoFileRule;
use App\Services\ImageProcessing\VideoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Лимиты видео (С18 пост-ревью 2026-11-23): длительность и разрешение
 * проверяются ffprobe до транскода.
 */
function makeTestVideo(float $duration = 2.0): string
{
    $binary = (string) config('laravel-ffmpeg.ffmpeg.binaries');

    if (! is_file($binary)) {
        test()->markTestSkipped('FFmpeg не найден: '.$binary);
    }

    $path = sys_get_temp_dir().'/larabooru-limit-'.uniqid().'.mp4';

    $process = new Process([
        $binary,
        '-y',
        '-f', 'lavfi',
        '-i', 'testsrc=size=160x120:rate=10:duration='.$duration,
        '-pix_fmt', 'yuv420p',
        $path,
    ]);

    $process->setTimeout(60)->run();

    if (! $process->isSuccessful() || ! is_file($path)) {
        test()->markTestSkipped('Не удалось сгенерировать тестовое видео.');
    }

    return $path;
}

function validateVideo(string $path): array
{
    $failures = [];

    (new VideoFileRule)->validate(
        'file',
        new UploadedFile($path, 'clip.mp4', 'video/mp4', null, true),
        function (string $message) use (&$failures): void {
            $failures[] = $message;
        },
    );

    return $failures;
}

test('a video longer than the configured limit is rejected with a clear message', function () {
    $source = makeTestVideo(2.0);
    config(['media.video.max_duration' => 1]);

    $failures = validateVideo($source);

    expect($failures)->toHaveCount(1)
        ->and($failures[0])->toContain('слишком длинное');

    @unlink($source);
});

test('a video within the limits passes the rule', function () {
    $source = makeTestVideo(2.0);

    expect(validateVideo($source))->toBe([]);

    @unlink($source);
});

test('the video service refuses to process an over-limit video before transcoding', function () {
    $source = makeTestVideo(2.0);
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $relative = 'tmp/limit-'.uniqid().'.mp4';
    $disk->makeDirectory('tmp');
    $disk->put($relative, (string) file_get_contents($source));

    config(['media.video.max_duration' => 1]);

    expect(fn () => app(VideoService::class)->process($relative))
        ->toThrow(VideoLimitExceededException::class);

    $disk->delete($relative);
    @unlink($source);
});

test('the video job fails before writing artifacts when the video is over the limit', function () {
    $source = makeTestVideo(2.0);
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $relative = 'tmp/limit-job-'.uniqid().'.mp4';
    $disk->makeDirectory('tmp');
    $disk->put($relative, (string) file_get_contents($source));

    config(['media.video.max_duration' => 1]);

    $post = Post::factory()->pending()->create();

    expect(fn () => ProcessUploadedVideoJob::dispatch($post->id, $relative, []))
        ->toThrow(VideoLimitExceededException::class);

    $post->refresh();

    expect($post->files()->where('type', PostFile::TYPE_SAMPLE)->exists())->toBeFalse()
        ->and($post->status)->toBe(Post::STATUS_PENDING);

    $disk->delete($relative);
    $post->forceDelete();
    @unlink($source);
});
