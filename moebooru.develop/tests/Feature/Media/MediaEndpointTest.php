<?php

use App\Contracts\MediaStorage;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\User;
use App\Services\Media\LocalMediaStorage;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;

/**
 * Endpoint `/media/{path}` (TZ_DEVELOPER.md 3.3, ADR-0013, ADR-0020).
 */
function mediaFixture(Post $post, string $path = 'originals/2026/11/test.png', string $content = 'fake-image'): string
{
    Storage::disk((string) config('media.disk', 'media'))->put($path, $content);

    PostFile::factory()->create([
        'post_id' => $post->id,
        'type' => PostFile::TYPE_ORIGINAL,
        'path' => $path,
    ]);

    return $path;
}

test('media storage contract resolves to local disk', function () {
    expect(app(MediaStorage::class))->toBeInstanceOf(LocalMediaStorage::class);
});

test('public post media is served to guests', function () {
    $path = mediaFixture(Post::factory()->create());

    $response = $this->get('/media/'.$path);

    $response->assertOk();
    expect((string) $response->headers->get('Cache-Control'))->toContain('immutable');
});

test('unlisted post media is served by direct link', function () {
    $path = mediaFixture(Post::factory()->unlisted()->create());

    $this->get('/media/'.$path)->assertOk();
});

test('private post media is hidden from guests and strangers', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $owner = User::factory()->create();
    $owner->assignRole('user');
    $stranger = User::factory()->create();
    $stranger->assignRole('user');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    $path = mediaFixture($post);

    $this->get('/media/'.$path)->assertNotFound();
    $this->actingAs($stranger)->get('/media/'.$path)->assertNotFound();
});

test('private post media is served to the author and staff', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $owner = User::factory()->create();
    $owner->assignRole('user');
    $moderator = User::factory()->create();
    $moderator->assignRole('moderator');

    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    $path = mediaFixture($post);

    $this->actingAs($owner)->get('/media/'.$path)->assertOk();
    $this->actingAs($moderator)->get('/media/'.$path)->assertOk();
});

test('missing file returns 404', function () {
    $this->get('/media/originals/2026/11/absent.png')->assertNotFound();
});
