<?php

use App\Events\PostStatusChanged;
use App\Jobs\ProcessUploadedPostJob;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * Публичный пост на время обработки уходит в `unlisted` и возвращается
 * в `public` после успешной обработки (согласовано 2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $this->user = User::factory()->create();
    $this->user->assignRole('user');
});

function uploadPng(string $visibility): UploadedFile
{
    $path = sys_get_temp_dir().'/larabooru-visibility-'.uniqid().'.png';
    app(ImageManager::class)->createImage(32, 24)->fill('#3366ff')->encodeUsingFormat(Format::PNG)->save($path);

    return new UploadedFile($path, 'image.png', 'image/png', null, true);
}

test('upload redirects to the post address (ulid while processing)', function () {
    Bus::fake([ProcessUploadedPostJob::class]);

    $response = $this->actingAs($this->user)
        ->post(route('posts.store'), ['file' => uploadPng('public'), 'visibility' => 'public']);

    $post = Post::query()->latest('id')->firstOrFail();

    // Пока пост обрабатывается, он `unlisted`+`pending` — канонический адрес
    // только ULID; числовой id непубличный пост не резолвит (D-1, волна 4).
    expect($post->visibility)->toBe(Post::VISIBILITY_UNLISTED);
    $response->assertRedirect('/posts/'.$post->ulid);
});

test('public upload is stored as unlisted while processing', function () {
    Bus::fake([ProcessUploadedPostJob::class]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), ['file' => uploadPng('public'), 'visibility' => 'public'])
        ->assertRedirectContains('/posts/');

    $post = Post::query()->latest('id')->firstOrFail();

    expect($post->visibility)->toBe(Post::VISIBILITY_UNLISTED)
        ->and($post->status)->toBe(Post::STATUS_PENDING);

    Bus::assertDispatched(ProcessUploadedPostJob::class, function (ProcessUploadedPostJob $job): bool {
        return $job->visibility === Post::VISIBILITY_PUBLIC;
    });
});

test('unlisted and private uploads keep their visibility', function (string $visibility) {
    Bus::fake([ProcessUploadedPostJob::class]);

    $this->actingAs($this->user)
        ->post(route('posts.store'), ['file' => uploadPng($visibility), 'visibility' => $visibility])
        ->assertRedirectContains('/posts/');

    $post = Post::query()->latest('id')->firstOrFail();

    expect($post->visibility)->toBe($visibility);

    Bus::assertDispatched(ProcessUploadedPostJob::class, function (ProcessUploadedPostJob $job): bool {
        return $job->visibility === null;
    });
})->with(['unlisted', 'private']);

test('processing restores public visibility', function () {
    $post = Post::factory()->pending()->create(['visibility' => Post::VISIBILITY_UNLISTED]);

    $disk = Storage::disk((string) config('media.disk', 'media'));
    $tempPath = 'tmp/visibility-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents(uploadPng('public')->getRealPath()));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, [], null, Post::VISIBILITY_PUBLIC);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->visibility)->toBe(Post::VISIBILITY_PUBLIC);

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
});

test('status event fires only after files are written', function () {
    $filesAtEvent = null;

    Event::listen(PostStatusChanged::class, function (PostStatusChanged $event) use (&$filesAtEvent): void {
        $filesAtEvent = $event->post->files()->count();
    });

    $post = Post::factory()->pending()->create(['visibility' => Post::VISIBILITY_UNLISTED]);

    $disk = Storage::disk((string) config('media.disk', 'media'));
    $tempPath = 'tmp/order-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents(uploadPng('public')->getRealPath()));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, [], null, Post::VISIBILITY_PUBLIC);

    // Иначе UI получает PostStatusChanged с пустым `files` и картинка не появляется.
    expect($filesAtEvent)->not->toBeNull()
        ->and($filesAtEvent)->toBeGreaterThan(0);

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
});

test('processing keeps unlisted when visibility was not public', function () {
    $post = Post::factory()->pending()->create(['visibility' => Post::VISIBILITY_UNLISTED]);

    $disk = Storage::disk((string) config('media.disk', 'media'));
    $tempPath = 'tmp/visibility-'.uniqid().'.png';
    $disk->makeDirectory('tmp');
    $disk->put($tempPath, (string) file_get_contents(uploadPng('public')->getRealPath()));

    ProcessUploadedPostJob::dispatch($post->id, $tempPath, []);

    $post->refresh();

    expect($post->status)->toBe(Post::STATUS_ACTIVE)
        ->and($post->visibility)->toBe(Post::VISIBILITY_UNLISTED);

    $post->clearMediaCollection('original');
    $post->files()->delete();
    $post->forceDelete();
});
