<?php

use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Счётчик скачиваний поста (ADR-0025, волна 14).
 *
 * `posts.downloads_count` растёт только на `GET /media/{path}?download=1` и только
 * для выдаваемых версий из `post_files` (`original`, `original_jpg`, `sample`).
 * Inline-просмотр, `HEAD`, `Range`, ответы 404 и служебные файлы (превью, кадры,
 * аватары) счётчик не трогают.
 */
beforeEach(function () {
    Storage::fake((string) config('media.disk', 'media'));
});

/** Кладёт файл на медиа-диск и строку `post_files` нужного типа. */
function downloadCountFile(Post $post, string $type = PostFile::TYPE_ORIGINAL, string $path = 'originals/2026/12/count.png'): string
{
    Storage::disk((string) config('media.disk', 'media'))->put($path, 'fake-image');

    PostFile::factory()->create([
        'post_id' => $post->id,
        'type' => $type,
        'path' => $path,
    ]);

    return $path;
}

/** Текущее значение счётчика (перечитываем из БД). */
function downloadsOf(Post $post): int
{
    return (int) $post->refresh()->downloads_count;
}

test('download flag increments the post counter', function () {
    $post = Post::factory()->create();
    $path = downloadCountFile($post);

    $this->get('/media/'.$path.'?download=1')->assertOk();
    expect(downloadsOf($post))->toBe(1);

    // Дедупликации нет: повторное скачивание тоже считается.
    $this->get('/media/'.$path.'?download=1')->assertOk();
    expect(downloadsOf($post))->toBe(2);
});

test('plain media view is not a download', function () {
    $post = Post::factory()->create();
    $path = downloadCountFile($post);

    $this->get('/media/'.$path)->assertOk();
    $this->get('/media/'.$path.'?download=0')->assertOk();

    expect(downloadsOf($post))->toBe(0);
});

test('service preview files are not counted as downloads', function () {
    $post = Post::factory()->create();
    $path = downloadCountFile($post, PostFile::TYPE_PREVIEW, 'previews/abc/abc-preview.webp');

    $this->get('/media/'.$path.'?download=1')->assertOk();

    expect(downloadsOf($post))->toBe(0);
});

test('animation frames are not counted as downloads', function () {
    $post = Post::factory()->create();
    $frame = 'frames/abc/0.webp';

    Storage::disk((string) config('media.disk', 'media'))->put($frame, 'fake-frame');
    PostFrame::factory()->create(['post_id' => $post->id, 'file_path' => $frame]);

    $this->get('/media/'.$frame.'?download=1')->assertOk();

    expect(downloadsOf($post))->toBe(0);
});

test('avatar downloads are not counted', function () {
    Storage::disk((string) config('media.disk', 'media'))->put('avatars/me.png', 'fake-avatar');
    UserProfile::factory()->create(['avatar_path' => 'avatars/me.png']);

    // Аватар не принадлежит посту: счётчика нет, но отдача вложением работает.
    $this->get('/media/avatars/me.png?download=1')
        ->assertOk()
        ->assertHeader('Content-Disposition');
});

test('private media is counted only for those who may see it', function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $owner = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->private()->create(['user_id' => $owner->id]);
    $path = downloadCountFile($post);

    // Гость получает 404 — инкремента нет (видимость проверяется до счётчика).
    $this->get('/media/'.$path.'?download=1')->assertNotFound();
    expect(downloadsOf($post))->toBe(0);

    $this->actingAs($owner)->get('/media/'.$path.'?download=1')->assertOk();
    expect(downloadsOf($post))->toBe(1);
});

test('head requests are not counted', function () {
    $post = Post::factory()->create();
    $path = downloadCountFile($post);

    $this->head('/media/'.$path.'?download=1')->assertOk();

    expect(downloadsOf($post))->toBe(0);
});

test('range requests are not counted as downloads', function () {
    $post = Post::factory()->create();
    $path = downloadCountFile($post);

    // Возобновляемая докачка кусками не должна накручивать счётчик.
    $this->get('/media/'.$path.'?download=1', ['Range' => 'bytes=0-3'])->assertStatus(206);

    expect(downloadsOf($post))->toBe(0);
});

test('post page exposes the download counter', function () {
    $post = Post::factory()->create();
    $path = downloadCountFile($post);

    $this->get('/media/'.$path.'?download=1')->assertOk();

    $this->get("/posts/{$post->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Show')
            ->where('post.downloads_count', 1));
});
