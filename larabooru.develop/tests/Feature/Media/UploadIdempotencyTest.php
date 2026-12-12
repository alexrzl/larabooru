<?php

use App\Jobs\ProcessUploadedPostJob;
use App\Models\AppSetting;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\User;
use App\Services\ImageProcessing\ImageService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Идемпотентность обработки загрузки (A2 ревью 2026-12-12, ADR-0026).
 *
 * Раньше `addMedia()` переносил temp-файл: сбой после него делал ретраи
 * `#[Tries(3)]` бесполезными, а финальный `failed()` оставлял пост `pending`
 * с занятым MD5. Теперь файл сохраняется (`preservingOriginal()`), temp
 * удаляется в конце, а `failed()` переводит пост в `failed` и освобождает MD5.
 */
function idempotencyPng(): string
{
    $path = sys_get_temp_dir().'/larabooru-idempotency-'.uniqid().'.png';
    // Цвет случайный: содержимое (значит и md5) уникально для каждого прогона,
    // иначе файлы прошлых тестов в storage/app/media мешают («каталог поверх файла»).
    app(ImageManager::class)
        ->createImage(640, 480)
        ->fill(sprintf('#%06x', random_int(0, 0xFFFFFF)))
        ->encodeUsingFormat(Format::PNG)
        ->save($path);

    return $path;
}

function idempotencyDisk()
{
    return Storage::disk((string) config('media.disk', 'media'));
}

test('a failure after addMedia keeps the temp file so the retry can finish', function () {
    $disk = idempotencyDisk();
    $source = idempotencyPng();
    $md5 = (string) md5_file($source);

    $post = Post::factory()->pending()->create(['md5' => $md5, 'file_ext' => 'png']);

    $tempPath = 'tmp/retry-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents($source));

    // PNG входит в fullFormats по умолчанию, поэтому после addMedia job пишет
    // JPG «увеличенной версии». Занимаем этот путь каталогом — Imagick упадёт
    // на записи, воспроизводя сбой «после addMedia». Остатки прошлых прогонов
    // (тот же файл = тот же md5) сначала убираем: каталог не создать поверх файла.
    $blocker = 'originals/'.now()->format('Y').'/'.now()->format('m').'/'.$md5.'.jpg';
    $disk->delete($blocker);
    $disk->makeDirectory($blocker);

    // Вызываем `handle()` напрямую, как повторная попытка воркера: через
    // sync-очередь Laravel пометил бы job failed и вызвал `failed()`.
    $job = new ProcessUploadedPostJob($post->id, $tempPath, []);

    expect(fn () => $job->handle(app(ImageService::class)))
        ->toThrow(ImagickException::class);

    // Главное: temp не «сожжён» — иначе повтор невозможен.
    expect($disk->exists($tempPath))->toBeTrue()
        ->and($post->fresh()->status)->toBe(Post::STATUS_PENDING);

    $disk->deleteDirectory($blocker);
    $job->handle(app(ImageService::class));

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeTrue()
        ->and($disk->exists($tempPath))->toBeFalse();

    $post->clearMediaCollection('original');
    $post->clearMediaCollection('frames');
    $post->files()->delete();
    $post->forceDelete();
    $disk->delete($blocker);
    @unlink($source);
});

test('a permanently failed job releases the md5 and allows re-uploading the file', function () {
    $disk = idempotencyDisk();
    $source = idempotencyPng();
    $md5 = (string) md5_file($source);

    $post = Post::factory()->pending()->create(['md5' => $md5, 'file_ext' => 'png']);

    $tempPath = 'tmp/failed-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents($source));

    (new ProcessUploadedPostJob($post->id, $tempPath))->failed(new RuntimeException('processing failed'));

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_FAILED)
        ->and($post->md5)->toBeNull()
        ->and($disk->exists($tempPath))->toBeFalse();

    // Освобождённый MD5 разрешает загрузить тот же файл снова.
    Bus::fake([ProcessUploadedPostJob::class]);
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->post(route('posts.store'), [
            'file' => new UploadedFile($source, 'again.png', 'image/png', null, true),
        ])
        ->assertRedirectContains('/posts/');

    expect(Post::query()->where('md5', $md5)->count())->toBe(1);

    $post->forceDelete();
    Post::query()->where('md5', $md5)->each(fn (Post $freshPost) => $freshPost->forceDelete());
    @unlink($source);
});

test('redelivering an already processed job does not duplicate media', function () {
    $disk = idempotencyDisk();
    $source = idempotencyPng();

    $post = Post::factory()->pending()->create();

    $tempPath = 'tmp/redeliver-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents($source));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->getMedia('original'))->toHaveCount(1);

    // Повторная доставка: temp вернулся (как после падения воркера) — guard
    // не должен плодить вторую медиа-строку.
    $disk->put($tempPath, (string) file_get_contents($source));
    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->getMedia('original'))->toHaveCount(1)
        ->and($disk->exists($tempPath))->toBeFalse();

    $post->clearMediaCollection('original');
    $post->clearMediaCollection('frames');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});

test('redelivering a published job does not touch the post when originals are not kept', function () {
    // С включённым «не сохранять оригинал» успешная обработка удаляет строку
    // `post_files.original`. Guard не должен из-за этого снова запускать
    // обработку: temp уже удалён, а `failed()` снёс бы живой active-пост.
    AppSetting::set('media_keep_original_images', '0');

    $disk = idempotencyDisk();
    $source = idempotencyPng();

    $post = Post::factory()->pending()->create();

    $tempPath = 'tmp/redeliver-no-original-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents($source));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeFalse()
        ->and($disk->exists($tempPath))->toBeFalse();

    $md5 = $post->md5;

    // Редоливери: temp уже удалён. Guard должен выйти раньше, чем ImageService
    // попытается прочитать отсутствующий файл.
    (new ProcessUploadedPostJob($post->id, $tempPath))->handle(app(ImageService::class));

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->md5)->toBe($md5)
        ->and($post->files()->where('type', PostFile::TYPE_PREVIEW)->exists())->toBeTrue();

    AppSetting::set('media_keep_original_images', '1');
    $post->clearMediaCollection('original');
    $post->clearMediaCollection('frames');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});
