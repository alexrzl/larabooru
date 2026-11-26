<?php

use App\Jobs\ProcessUploadedPostJob;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч B — загрузка поста через API (multipart → CreatePostAction).
 *
 * Валидация API совпадает с веб-загрузкой (Д5 пост-ревью 2026-11-23):
 * `max:`, `mimes:` и `ImageFileRule`/`VideoFileRule`; расширение берётся из
 * содержимого (`MediaType`), а не из имени файла (С23).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function uploaderUser(array $abilities = ['posts.read', 'posts.write']): array
{
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->assignRole('user');

    return [$user, $user->createToken('tests', $abilities)->plainTextToken];
}

/**
 * Настоящий `UploadedFile` (не `Illuminate\Http\Testing\File`) — только он, как и в
 * продакшене, определяет MIME по содержимому: fake-файл подменяет `getMimeType()`
 * типом по имени, поэтому на нём нельзя проверить расхождение имени и содержимого.
 */
function uploadFixture(string $path, string $name, string $clientMime): UploadedFile
{
    return new UploadedFile($path, $name, $clientMime, null, true);
}

/** Валидный PNG 10×10 во временном файле. */
function pngFixturePath(): string
{
    $path = sys_get_temp_dir().'/larabooru-upload-'.uniqid().'.png';

    $image = imagecreatetruecolor(10, 10);
    imagefill($image, 0, 0, imagecolorallocate($image, 34, 170, 102));
    imagepng($image, $path);

    return $path;
}

test('a user can upload a post through the api', function () {
    Bus::fake([ProcessUploadedPostJob::class]);

    [$user, $token] = uploaderUser();

    $this->withToken($token)
        ->postJson('/api/v1/posts', [
            'file' => UploadedFile::fake()->image('art.png', 100, 100),
            'tags' => '1girl solo',
            'rating' => 'safe',
        ])
        ->assertCreated()
        ->assertJsonPath('data.rating', 'safe');

    $post = Post::query()->where('user_id', $user->id)->firstOrFail();

    expect($post->status)->toBe(Post::STATUS_PENDING)
        ->and($post->file_ext)->toBe('png');

    Bus::assertDispatched(ProcessUploadedPostJob::class);
});

test('a duplicate upload is rejected by md5', function () {
    Bus::fake([ProcessUploadedPostJob::class]);

    [, $token] = uploaderUser();

    $path = pngFixturePath();

    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => uploadFixture($path, 'one.png', 'image/png')])
        ->assertCreated();

    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => uploadFixture($path, 'two.png', 'image/png')])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

test('upload rejects a file that is not an image', function () {
    [, $token] = uploaderUser();

    // Д5 пост-ревью: раньше здесь хватало `required,file`, и на медиа-диск
    // попадал файл любого типа.
    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => UploadedFile::fake()->createWithContent('fake.png', 'not-an-image')])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

test('an image named like a video is rejected', function () {
    [, $token] = uploaderUser();

    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => uploadFixture(pngFixturePath(), 'clip.webm', 'video/webm')])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});

test('the stored extension comes from the content, not from the file name', function () {
    Bus::fake([ProcessUploadedPostJob::class]);

    [$user, $token] = uploaderUser();

    // С23 пост-ревью: PNG с именем `.jpg` раньше получал `file_ext = 'jpg'`.
    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => uploadFixture(pngFixturePath(), 'art.jpg', 'image/jpeg')])
        ->assertCreated();

    $post = Post::query()->where('user_id', $user->id)->firstOrFail();

    expect($post->file_ext)->toBe('png')
        ->and($post->status)->toBe(Post::STATUS_PENDING);
});

test('upload without the posts.write ability is forbidden', function () {
    [, $token] = uploaderUser(['posts.read']);

    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => UploadedFile::fake()->image('x.png', 5, 5)])
        ->assertForbidden();
});

test('guest upload is rejected', function () {
    $this->postJson('/api/v1/posts', ['file' => UploadedFile::fake()->image('x.png', 5, 5)])
        ->assertUnauthorized();
});
