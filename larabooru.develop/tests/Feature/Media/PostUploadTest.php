<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Загрузка поста (TZ_DEVELOPER.md 3.4, Фаза 5).
 */
function uploadedPng(): UploadedFile
{
    $path = sys_get_temp_dir().'/larabooru-upload-'.uniqid().'.png';
    app(ImageManager::class)->createImage(320, 240)->fill('#ff8800')->encodeUsingFormat(Format::PNG)->save($path);

    return new UploadedFile($path, 'upload.png', 'image/png', null, true);
}

test('guests cannot open the upload page', function () {
    $this->get(route('posts.create'))->assertRedirect(route('login'));
});

test('upload page renders limits and extensions', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    // Форма загрузки — модалка на списке постов (2026-11-26).
    $this->actingAs($user)
        ->get(route('posts.create'))
        ->assertRedirect('/posts?modal=create');

    $this->actingAs($user)
        ->get('/posts?modal=create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('posts/Index')
            ->has('limits.image')
            ->has('limits.video')
            ->has('extensions.image')
            ->has('extensions.video')
        );
});

test('user uploads an image and the post is processed', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $response = $this->actingAs($user)->post(route('posts.store'), [
        'file' => uploadedPng(),
        'tags' => '1girl cat_ears',
        'rating' => 'safe',
        'visibility' => 'public',
    ]);

    $response->assertRedirectContains('/posts/');

    $post = Post::query()->where('user_id', $user->id)->first();

    expect($post)->not->toBeNull()
        ->and($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->tags_string)->toContain('1girl')
        ->and($post->tags_string)->toContain('cat_ears')
        ->and($post->files()->where('type', 'original')->exists())->toBeTrue();
});

test('duplicate upload is rejected by md5', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $first = $this->actingAs($user)->post(route('posts.store'), ['file' => uploadedPng()]);
    $first->assertRedirectContains('/posts/');

    $post = Post::query()->firstOrFail();
    $original = Storage::disk((string) config('media.disk', 'media'))->get($post->files()->value('path'));

    $duplicatePath = sys_get_temp_dir().'/larabooru-dup-'.uniqid().'.png';
    file_put_contents($duplicatePath, $original);
    $duplicate = new UploadedFile($duplicatePath, 'dup.png', 'image/png', null, true);

    $this->actingAs($user)
        ->post(route('posts.store'), ['file' => $duplicate])
        ->assertSessionHasErrors('file');

    expect(Post::query()->count())->toBe(1);
});

test('non-image file is rejected', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->post(route('posts.store'), [
            'file' => UploadedFile::fake()->create('notes.txt', 4, 'text/plain'),
        ])
        ->assertSessionHasErrors('file');
});

test('a file of a soft-deleted post is rejected without a server error', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $this->actingAs($user)
        ->post(route('posts.store'), ['file' => uploadedPng()])
        ->assertRedirectContains('/posts/');

    $post = Post::query()->firstOrFail();
    $original = Storage::disk((string) config('media.disk', 'media'))->get($post->files()->value('path'));

    // Уникальный индекс `posts.md5` держится и для мягко удалённых строк:
    // повторная загрузка того же файла должна давать ошибку валидации, а не 500.
    $post->delete();

    $path = sys_get_temp_dir().'/larabooru-dup-trashed-'.uniqid().'.png';
    file_put_contents($path, $original);
    $duplicate = new UploadedFile($path, 'dup.png', 'image/png', null, true);

    $this->actingAs($user)
        ->post(route('posts.store'), ['file' => $duplicate])
        ->assertSessionHasErrors('file');

    expect(Post::query()->withTrashed()->count())->toBe(1)
        ->and(Post::query()->withTrashed()->firstOrFail()->trashed())->toBeTrue();
});
