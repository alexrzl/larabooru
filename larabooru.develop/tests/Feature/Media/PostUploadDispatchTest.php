<?php

use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\ProcessUploadedVideoJob;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

/**
 * Контроллер загрузки должен выбирать правильный job по типу файла
 * (TZ_DEVELOPER.md 3.2, 3.4; регрессия: видео уходило в image-job).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $this->user = User::factory()->create();
    $this->user->assignRole('user');
});

test('image upload dispatches the image job', function () {
    Bus::fake([ProcessUploadedPostJob::class, ProcessUploadedVideoJob::class]);

    $path = tempnam(sys_get_temp_dir(), 'img').'.png';
    $image = imagecreatetruecolor(32, 24);
    imagepng($image, $path);
    imagedestroy($image);

    $file = new UploadedFile($path, 'image.png', 'image/png', null, true);

    $this->actingAs($this->user)
        ->post(route('posts.store'), ['file' => $file])
        ->assertRedirectContains('/posts/');

    Bus::assertDispatched(ProcessUploadedPostJob::class);
    Bus::assertNotDispatched(ProcessUploadedVideoJob::class);
});

test('video upload dispatches the video job', function () {
    $ffmpeg = (string) config('laravel-ffmpeg.ffmpeg.binaries');

    if (! is_file($ffmpeg) && ! is_executable($ffmpeg)) {
        $this->markTestSkipped('FFmpeg не найден: '.$ffmpeg);
    }

    $source = sys_get_temp_dir().'/larabooru-dispatch-'.uniqid().'.mp4';
    exec(sprintf('%s -y -f lavfi -i testsrc=size=160x120:rate=10:duration=1 -pix_fmt yuv420p %s', escapeshellarg($ffmpeg), escapeshellarg($source)), $out, $code);

    if ($code !== 0 || ! is_file($source)) {
        $this->markTestSkipped('Не удалось сгенерировать видео.');
    }

    Bus::fake([ProcessUploadedPostJob::class, ProcessUploadedVideoJob::class]);

    $file = new UploadedFile($source, 'clip.mp4', 'video/mp4', null, true);

    $this->actingAs($this->user)
        ->post(route('posts.store'), ['file' => $file])
        ->assertRedirectContains('/posts/');

    Bus::assertDispatched(ProcessUploadedVideoJob::class);
    Bus::assertNotDispatched(ProcessUploadedPostJob::class);

    expect(Post::query()->where('file_ext', 'mp4')->exists())->toBeTrue();
});

test('video is processed end-to-end by the video job', function () {
    $ffmpeg = (string) config('laravel-ffmpeg.ffmpeg.binaries');

    if (! is_file($ffmpeg) && ! is_executable($ffmpeg)) {
        $this->markTestSkipped('FFmpeg не найден.');
    }

    $source = sys_get_temp_dir().'/larabooru-e2e-'.uniqid().'.mp4';
    exec(sprintf('%s -y -f lavfi -i testsrc=size=160x120:rate=10:duration=1 -pix_fmt yuv420p %s', escapeshellarg($ffmpeg), escapeshellarg($source)), $out, $code);

    if ($code !== 0 || ! is_file($source)) {
        $this->markTestSkipped('Не удалось сгенерировать видео.');
    }

    $file = new UploadedFile($source, 'e2e.mp4', 'video/mp4', null, true);

    $this->actingAs($this->user)
        ->post(route('posts.store'), ['file' => $file])
        ->assertRedirectContains('/posts/');

    $post = Post::query()->where('file_ext', 'mp4')->firstOrFail();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->files()->where('type', 'original')->exists())->toBeTrue()
        ->and($post->files()->where('type', 'preview')->exists())->toBeTrue()
        ->and($post->files()->where('type', 'sample')->exists())->toBeTrue();

    // Чистим только созданные тестом файлы: `deleteDirectory` снёс бы
    // .gitignore-заглушки каталогов медиа.
    $disk = Storage::disk((string) config('media.disk', 'media'));

    $post->files()->pluck('path')->each(function (string $path) use ($disk): void {
        $disk->delete($path);
    });

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});
