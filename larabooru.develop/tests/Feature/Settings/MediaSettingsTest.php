<?php

use App\Jobs\ProcessUploadedPostJob;
use App\Models\AppSetting;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\User;
use App\Support\Media\MediaSettings;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Админ-настройки обработки медиа (согласовано 2026-11-28): превью, сжатие
 * увеличенной версии, форматы, «сохранять оригинал».
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole('admin');
});

function mediaTempPng(): string
{
    $path = sys_get_temp_dir().'/larabooru-media-'.uniqid().'.png';
    app(ImageManager::class)->createImage(640, 480)->fill('#2288cc')->encodeUsingFormat(Format::PNG)->save($path);

    return $path;
}

function runMediaJob(Post $post, string $path): void
{
    $disk = Storage::disk((string) config('media.disk', 'media'));
    $relative = 'tmp/test-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($relative, (string) file_get_contents($path));

    ProcessUploadedPostJob::dispatch($post->id, $relative, []);
}

function cleanupMediaPost(Post $post): void
{
    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
}

test('admin sees media settings on the settings page', function () {
    $this->actingAs($this->admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('platform_settings.media_preview_size', 400)
            ->where('platform_settings.media_preview_square', false)
            ->where('platform_settings.media_full_quality', 90)
            ->where('platform_settings.media_full_formats', ['png'])
            ->where('platform_settings.media_keep_original_images', true)
            ->where('platform_settings.media_keep_original_videos', true));
});

test('admin can update media settings', function () {
    $this->actingAs($this->admin)
        ->patch('/admin/settings/platform', [
            'home_mode' => 'latest',
            'media_preview_size' => 250,
            'media_preview_square' => true,
            'media_full_quality' => 60,
            'media_full_formats' => ['png', 'jpg'],
            'media_video_formats' => ['webm'],
            'media_keep_original_images' => false,
            'media_keep_original_videos' => false,
            'media_image_limit' => '75M',
            'media_video_limit' => '1G',
        ])
        ->assertSessionHasNoErrors();

    expect(MediaSettings::previewSize())->toBe(250)
        ->and(MediaSettings::previewSquare())->toBeTrue()
        ->and(MediaSettings::fullQuality())->toBe(60)
        ->and(MediaSettings::fullFormats())->toBe(['png', 'jpg'])
        ->and(MediaSettings::videoFormats())->toBe(['webm'])
        ->and(MediaSettings::keepOriginalImages())->toBeFalse()
        ->and(MediaSettings::keepOriginalVideos())->toBeFalse()
        ->and(MediaSettings::imageLimit())->toBe('75M')
        ->and(MediaSettings::videoLimit())->toBe('1G')
        ->and(MediaSettings::imageLimitKb())->toBe(75 * 1024)
        ->and(MediaSettings::videoLimitKb())->toBe(1024 * 1024);
});

test('media settings validation rejects out-of-range values', function () {
    $this->actingAs($this->admin)
        ->patch('/admin/settings/platform', [
            'home_mode' => 'latest',
            'media_preview_size' => 50,
            'media_full_quality' => 5,
            'media_full_formats' => ['exe'],
            'media_image_limit' => 'много',
            'media_video_limit' => '500M',
        ])
        ->assertSessionHasErrors(['media_preview_size', 'media_full_quality', 'media_full_formats.0', 'media_image_limit']);
});

/**
 * V12.4 ревью 2026-11-28: на странице настроек была одна форма-ловушка —
 * правка в первой секции терялась при сохранении второй. Теперь обе секции
 * уходят одним запросом `PATCH /admin/settings/all`.
 */
test('combined settings form saves personal and platform sections together', function () {
    $this->actingAs($this->admin)
        ->patch('/admin/settings/all', [
            'per_page' => 42,
            'default_image_size' => 'preview',
            'show_samples' => true,
            'hide_ads' => true,
            'receive_dmails' => false,
            'comment_filter' => 'spam',
            'home_mode' => 'counter',
            'sidebar_tags_popular' => true,
            'media_preview_size' => 320,
            'media_preview_square' => true,
            'media_full_quality' => 70,
            'media_full_formats' => ['png', 'webp'],
            'media_video_formats' => ['webm'],
            'media_keep_original_images' => false,
            'media_keep_original_videos' => false,
            'media_image_limit' => '60M',
            'media_video_limit' => '600M',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $settings = $this->admin->settings()->firstOrFail();

    expect((int) $settings->per_page)->toBe(42)
        ->and($settings->default_image_size)->toBe('preview')
        ->and((bool) $settings->hide_ads)->toBeTrue()
        ->and((bool) $settings->receive_dmails)->toBeFalse()
        ->and($settings->comment_filter)->toBe('spam')
        ->and(AppSetting::get('home_mode'))->toBe('counter')
        ->and(MediaSettings::previewSize())->toBe(320)
        ->and(MediaSettings::fullQuality())->toBe(70)
        ->and(MediaSettings::imageLimit())->toBe('60M')
        ->and(MediaSettings::videoLimit())->toBe('600M');
});

test('an empty comment filter is saved as an empty string', function () {
    $this->actingAs($this->admin)
        ->patch('/admin/settings/all', [
            'per_page' => 20,
            'default_image_size' => 'sample',
            'comment_filter' => '',
            'home_mode' => 'latest',
            'media_preview_size' => 400,
            'media_full_quality' => 90,
            'media_full_formats' => ['png', 'webp'],
            'media_video_formats' => ['webm'],
            'media_image_limit' => '50M',
            'media_video_limit' => '500M',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $settings = $this->admin->settings()->firstOrFail();

    expect($settings->comment_filter)->toBe('')
        ->and(MediaSettings::fullFormats())->toContain('webp');
});

test('combined settings form validates both sections', function () {
    $this->actingAs($this->admin)
        ->patch('/admin/settings/all', [
            'per_page' => 5,
            'default_image_size' => 'huge',
            'home_mode' => 'nope',
            'media_preview_size' => 10,
            'media_full_quality' => 200,
            'media_image_limit' => 'много',
            'media_video_limit' => '500M',
        ])
        ->assertSessionHasErrors([
            'per_page',
            'default_image_size',
            'home_mode',
            'media_preview_size',
            'media_full_quality',
            'media_image_limit',
        ]);
});

test('combined settings form is forbidden for regular users', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->patch('/admin/settings/all', [
            'per_page' => 42,
            'default_image_size' => 'preview',
            'home_mode' => 'counter',
            'media_preview_size' => 320,
            'media_full_quality' => 70,
            'media_image_limit' => '60M',
            'media_video_limit' => '600M',
        ])
        ->assertForbidden();
});

test('preview size setting is applied to generated preview', function () {
    AppSetting::set('media_preview_size', '220');

    $post = Post::factory()->pending()->create();
    $path = mediaTempPng();

    runMediaJob($post, $path);

    $preview = $post->files()->where('type', PostFile::TYPE_PREVIEW)->firstOrFail();
    $absolute = Storage::disk((string) config('media.disk', 'media'))->path($preview->path);
    $image = new Imagick($absolute);

    expect(max($image->getImageWidth(), $image->getImageHeight()))->toBeLessThanOrEqual(220);

    $image->clear();
    cleanupMediaPost($post);
    @unlink($path);
});

test('disabled originals are dropped and download falls back to sample', function () {
    AppSetting::set('media_keep_original_images', '0');

    $post = Post::factory()->pending()->create();
    $path = mediaTempPng();

    runMediaJob($post, $path);

    $post->refresh();

    expect($post->files()->where('type', PostFile::TYPE_ORIGINAL)->exists())->toBeFalse()
        ->and($post->files()->where('type', PostFile::TYPE_SAMPLE)->exists())->toBeTrue();

    $props = $this->get("/posts/{$post->id}")->viewData('page')['props'];

    expect($props['post']['downloads']['full']['format'])->toBe('webp');
    expect($props['post']['downloads']['png'])->toBeNull();

    cleanupMediaPost($post);
    @unlink($path);
});
