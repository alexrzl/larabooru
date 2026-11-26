<?php

use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\RegeneratePreviewsJob;
use App\Models\Post;
use App\Models\PostFile;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Перегенерация производных (Н8 пост-ревью 2026-11-23).
 *
 * Проверяем главное: артефакты пересобираются, оригинал не теряется, дублей
 * медиа-строк нет, а команда даёт job точку входа.
 */
function makeRegenerationPng(): string
{
    $path = sys_get_temp_dir().'/larabooru-regen-'.uniqid().'.png';
    app(ImageManager::class)->createImage(480, 320)->fill('#aa5500')->encodeUsingFormat(Format::PNG)->save($path);

    return $path;
}

test('regeneration rebuilds artifacts and keeps the original in place', function () {
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $post = Post::factory()->pending()->create();
    $source = makeRegenerationPng();
    $tempPath = 'tmp/regen-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents($source));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();
    $originalPath = $post->files()->where('type', PostFile::TYPE_ORIGINAL)->value('path');

    expect($originalPath)->not->toBeNull()
        ->and($disk->exists((string) $originalPath))->toBeTrue();

    RegeneratePreviewsJob::dispatch($post->id);

    $post->refresh();
    $newOriginal = $post->files()->where('type', PostFile::TYPE_ORIGINAL)->value('path');

    expect($newOriginal)->toBe($originalPath)
        ->and($disk->exists((string) $newOriginal))->toBeTrue()
        ->and($post->files()->where('type', PostFile::TYPE_PREVIEW)->exists())->toBeTrue()
        ->and($post->files()->where('type', PostFile::TYPE_SAMPLE)->exists())->toBeTrue()
        // Медиа-строки не задублировались: перед обработкой старые удалены.
        ->and($post->getMedia('original'))->toHaveCount(1);

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
    @unlink($source);
});

test('the artisan command dispatches regeneration only for a known post', function () {
    $post = Post::factory()->pending()->create();

    $this->artisan('media:regenerate-previews', ['post' => $post->ulid])
        ->assertSuccessful();

    $this->artisan('media:regenerate-previews', ['post' => 'no-such-ulid'])
        ->assertFailed();

    $post->forceDelete();
});
