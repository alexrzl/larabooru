<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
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

test('a racing duplicate upload is a validation error on the web', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $source = uploadedPng();
    $md5 = (string) md5_file((string) $source->getRealPath());

    // Гонка: между пре-чеком `exists()` и INSERT конкурент успевает вставить
    // строку с тем же md5 — сработает `catch` уникального индекса. Это должна
    // быть ошибка валидации, а не 500 (A1 ревью 2026-12-12).
    Post::creating(function () use ($md5): void {
        Post::withoutEvents(fn () => Post::factory()->create(['md5' => $md5]));
    });

    try {
        $this->actingAs($user)
            ->post(route('posts.store'), ['file' => $source])
            ->assertSessionHasErrors('file');
    } finally {
        // Model-события не сбрасываются между тестами: разовый listener снимаем,
        // иначе он «стреляет» в следующих тестах того же процесса.
        Event::forget('eloquent.creating: '.Post::class);
    }

    // БД после абортированного INSERT в тестовой транзакции недоступна
    // («current transaction is aborted»), поэтому подтверждаем только
    // пользовательский контракт: ошибка валидации вместо 500.
});

test('a failed temp-file write leaves no orphan post', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $disk = Mockery::mock(FilesystemAdapter::class);
    $disk->shouldReceive('putFileAs')->once()->andReturn(false);
    Storage::shouldReceive('disk')->with('media')->andReturn($disk);

    $this->actingAs($user)
        ->post(route('posts.store'), ['file' => uploadedPng()])
        ->assertStatus(500);

    // Файл пишется раньше строки поста: при сбое записи поста не остаётся.
    expect(Post::query()->count())->toBe(0);
});

test('file type is chosen by content, not by the client file name', function () {
    $this->seed(RoleAndPermissionSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('user');

    $path = sys_get_temp_dir().'/larabooru-mismatch-'.uniqid().'.png';
    app(ImageManager::class)->createImage(64, 64)->fill('#000000')->encodeUsingFormat(Format::PNG)->save($path);

    // G7 ревью 2026-12-12: клиент называет файл видео (`clip.mp4`), но
    // содержимое — PNG. Валидация должна идти по содержимому, как обработка.
    $file = new UploadedFile($path, 'clip.mp4', 'video/mp4', null, true);

    $this->actingAs($user)
        ->post(route('posts.store'), ['file' => $file, 'tags' => 'queuecheck'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $post = Post::query()->latest('id')->first();

    expect($post)->not->toBeNull()
        ->and($post->file_ext)->toBe('png')
        ->and($post->tags_array)->toContain('queuecheck');
});
