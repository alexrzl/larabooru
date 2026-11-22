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
    $bytes = str_repeat('PNGDATA', 256);

    $first = UploadedFile::fake()->createWithContent('one.png', $bytes);
    $this->withToken($token)->postJson('/api/v1/posts', ['file' => $first])->assertCreated();

    $second = UploadedFile::fake()->createWithContent('two.png', $bytes);

    $this->withToken($token)
        ->postJson('/api/v1/posts', ['file' => $second])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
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
