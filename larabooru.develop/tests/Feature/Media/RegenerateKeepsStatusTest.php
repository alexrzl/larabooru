<?php

use App\Events\PostStatusChanged;
use App\Jobs\ProcessUploadedPostJob;
use App\Jobs\RegeneratePreviewsJob;
use App\Models\AppSetting;
use App\Models\Post;
use App\Models\PostFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * B19: перегенерация производных не публикует пост. `media:regenerate-previews`
 * для `flagged`/`deleted` поста не должна возвращать его в ленту и рассылать
 * `PostStatusChanged`; обычная обработка загрузки по-прежнему публикует пост.
 */
function regenStatusPng(): string
{
    $path = sys_get_temp_dir().'/larabooru-regen-status-'.uniqid().'.png';
    app(ImageManager::class)->createImage(480, 320)->fill('#aa5500')->encodeUsingFormat(Format::PNG)->save($path);

    return $path;
}

/**
 * Пост с реальным оригиналом на media-диске — исходник для перегенерации.
 */
function regenStatusPost(string $status, string $visibility = Post::VISIBILITY_PUBLIC): Post
{
    $post = Post::factory()->withFiles()->create([
        'status' => $status,
        'visibility' => $visibility,
        'file_ext' => 'png',
    ]);

    $original = $post->files()->where('type', PostFile::TYPE_ORIGINAL)->firstOrFail();
    $disk = Storage::disk((string) config('media.disk', 'media'));

    $source = regenStatusPng();
    $disk->makeDirectory(dirname((string) $original->path));
    $disk->put((string) $original->path, (string) file_get_contents($source));
    @unlink($source);

    return $post;
}

function cleanupRegenStatusPost(Post $post): void
{
    $post->clearMediaCollection('original');
    $post->clearMediaCollection('frames');
    $post->files()->delete();
    $post->forceDelete();
}

test('regeneration keeps a flagged post hidden and sends no status change', function () {
    Event::fake([PostStatusChanged::class]);

    $post = regenStatusPost(Post::STATUS_FLAGGED);

    RegeneratePreviewsJob::dispatch($post->id);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_FLAGGED)
        ->and($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeTrue()
        ->and($post->getMedia('original'))->toHaveCount(1);

    Event::assertNotDispatched(PostStatusChanged::class);

    cleanupRegenStatusPost($post);
});

test('regeneration keeps a deleted post deleted', function () {
    Event::fake([PostStatusChanged::class]);

    $post = regenStatusPost(Post::STATUS_DELETED);

    RegeneratePreviewsJob::dispatch($post->id);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_DELETED);

    Event::assertNotDispatched(PostStatusChanged::class);

    cleanupRegenStatusPost($post);
});

test('regeneration keeps an active post active', function () {
    Event::fake([PostStatusChanged::class]);

    $post = regenStatusPost(Post::STATUS_ACTIVE);

    RegeneratePreviewsJob::dispatch($post->id);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE);

    Event::assertNotDispatched(PostStatusChanged::class);

    cleanupRegenStatusPost($post);
});

test('regeneration does not change unlisted visibility', function () {
    $post = regenStatusPost(Post::STATUS_ACTIVE, Post::VISIBILITY_UNLISTED);

    RegeneratePreviewsJob::dispatch($post->id);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->visibility)->toBe(Post::VISIBILITY_UNLISTED);

    cleanupRegenStatusPost($post);
});

test('regeneration keeps the original even when originals are disabled', function () {
    // Настройка «не сохранять оригинал» относится к публикации загрузки, а не к
    // перегенерации: regenerate читает оригинал как источник (риск Pro-ревью).
    AppSetting::set('media_keep_original_images', '0');

    $post = regenStatusPost(Post::STATUS_ACTIVE);

    RegeneratePreviewsJob::dispatch($post->id);

    $post->refresh();

    expect($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeTrue()
        ->and($post->getMedia('original'))->toHaveCount(1);

    AppSetting::set('media_keep_original_images', '1');
    cleanupRegenStatusPost($post);
});

test('a normal upload processing job still publishes the post', function () {
    $post = Post::factory()->pending()->create();

    $disk = Storage::disk((string) config('media.disk', 'media'));
    $tempPath = 'tmp/regen-publish-'.uniqid().'.png';
    $disk->makeDirectory('tmp');

    $source = regenStatusPng();
    $disk->put($tempPath, (string) file_get_contents($source));
    @unlink($source);

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE);

    cleanupRegenStatusPost($post);
});
