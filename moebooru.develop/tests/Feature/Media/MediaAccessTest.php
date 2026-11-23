<?php

use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * Доступ к `/media/{path}` (Д1, Н2, С19 пост-ревью 2026-11-23).
 *
 * Проверяем то, чего не покрывал `MediaEndpointTest`: файл без владельца,
 * мягко удалённый и снятый модерацией пост, аватары, неканонические пути,
 * `Content-Disposition` для не-медиа типов и кэш приватных файлов.
 */
beforeEach(function () {
    Storage::fake((string) config('media.disk', 'media'));
});

/** Кладёт файл на медиа-диск и возвращает путь. */
function mediaAccessFixture(string $path, string $content = 'fake-image'): string
{
    Storage::disk((string) config('media.disk', 'media'))->put($path, $content);

    return $path;
}

/** Валидный PNG 1×1: `mimeType()` определяет тип по содержимому. */
function mediaAccessPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==');
}

test('a media file without an owner is not served', function () {
    $path = mediaAccessFixture('tmp/'.fake()->uuid().'.png', mediaAccessPng());

    $this->get('/media/'.$path)->assertNotFound();
});

test('an avatar file without a profile owner is not served', function () {
    mediaAccessFixture('avatars/orphan.png', mediaAccessPng());

    $this->get('/media/avatars/orphan.png')->assertNotFound();
});

test('an avatar bound to a profile is served publicly and cached', function () {
    $user = User::factory()->create();
    $path = mediaAccessFixture('avatars/owned.png', mediaAccessPng());
    UserProfile::factory()->create(['user_id' => $user->id, 'avatar_path' => $path]);

    $response = $this->get('/media/'.$path);

    $response->assertOk();

    expect((string) $response->headers->get('Cache-Control'))
        ->toContain('public')
        ->toContain('immutable');
});

test('frames bound to a post are served', function () {
    $post = Post::factory()->create();
    $path = mediaAccessFixture('frames/'.$post->md5.'/0.webp', 'fake-frame');
    PostFrame::factory()->create(['post_id' => $post->id, 'file_path' => $path]);

    $this->get('/media/'.$path)->assertOk();
});

test('media of a soft-deleted post is hidden from guests and kept for staff', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $owner = User::factory()->create();
    $owner->assignRole('user');
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    $post = Post::factory()->create(['user_id' => $owner->id]);
    $path = mediaAccessFixture('originals/2026/11/trashed.png', mediaAccessPng());
    PostFile::factory()->create(['post_id' => $post->id, 'path' => $path]);

    $post->delete();

    $this->get('/media/'.$path)->assertNotFound();
    $this->actingAs($owner)->get('/media/'.$path)->assertNotFound();
    $this->actingAs($moderator)->get('/media/'.$path)->assertOk();
});

test('media of a post deleted by moderation is hidden from guests', function () {
    $post = Post::factory()->create(['status' => Post::STATUS_DELETED]);
    $path = mediaAccessFixture('originals/2026/11/moderated.png', mediaAccessPng());
    PostFile::factory()->create(['post_id' => $post->id, 'path' => $path]);

    $this->get('/media/'.$path)->assertNotFound();
});

test('non-canonical paths never resolve to a served file', function () {
    $user = User::factory()->create();
    $path = mediaAccessFixture('avatars/owned.png', mediaAccessPng());
    UserProfile::factory()->create(['user_id' => $user->id, 'avatar_path' => $path]);

    // Контроль: канонический путь работает, значит проверка ниже — про путь, а не про владельца.
    $this->get('/media/'.$path)->assertOk();

    $this->get('/media/avatars/./owned.png')->assertNotFound();
    $this->get('/media/avatars//owned.png')->assertNotFound();
    $this->get('/media/avatars/no-such-dir/../owned.png')->assertNotFound();
    $this->get('/media/avatars/%2e%2e/avatars/owned.png')->assertNotFound();
});

test('non-media types are served as an attachment', function () {
    $post = Post::factory()->create();

    $html = mediaAccessFixture('originals/2026/11/page.html', '<!DOCTYPE html><html><body>x</body></html>');
    PostFile::factory()->create(['post_id' => $post->id, 'path' => $html]);

    $svg = mediaAccessFixture('originals/2026/11/picture.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    PostFile::factory()->create(['post_id' => $post->id, 'path' => $svg]);

    expect((string) $this->get('/media/'.$html)->headers->get('Content-Disposition'))->toContain('attachment')
        ->and((string) $this->get('/media/'.$svg)->headers->get('Content-Disposition'))->toContain('attachment');
});

test('images are served inline', function () {
    $post = Post::factory()->create();
    $path = mediaAccessFixture('originals/2026/11/pixel.png', mediaAccessPng());
    PostFile::factory()->create(['post_id' => $post->id, 'path' => $path]);

    $response = $this->get('/media/'.$path);

    $response->assertOk();

    expect((string) $response->headers->get('Content-Type'))->toContain('image/png')
        ->and((string) $response->headers->get('Content-Disposition'))->not->toContain('attachment');
});

test('private post media is never publicly cacheable', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $owner = User::factory()->create();
    $owner->assignRole('user');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    $path = mediaAccessFixture('originals/2026/11/private.png', mediaAccessPng());
    PostFile::factory()->create(['post_id' => $post->id, 'path' => $path]);

    $response = $this->actingAs($owner)->get('/media/'.$path);

    $response->assertOk();

    $cache = (string) $response->headers->get('Cache-Control');

    expect($cache)->toContain('private')
        ->and($cache)->toContain('no-store')
        ->and($cache)->not->toContain('public');
});
