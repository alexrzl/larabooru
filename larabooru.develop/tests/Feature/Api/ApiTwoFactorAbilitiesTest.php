<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * B15 (решение D-2): API не проходит `two-factor-challenge`, поэтому токен
 * пользователя с включённым 2FA получает только `posts.read` — без
 * `posts.write`, `tags.write`, `notes.write`, `dmail` и `admin`.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function twoFactorApiUser(array $attributes = []): User
{
    return User::factory()->withTwoFactor()->create(array_merge([
        'email' => 'two-factor-api@example.com',
        'password' => Hash::make('secret-password'),
    ], $attributes));
}

test('a user with two-factor gets a read-only token and cannot post', function () {
    $user = twoFactorApiUser();
    $user->assignRole('user');

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-password',
    ])->assertCreated();

    expect($response->json('abilities'))->toBe(['posts.read'])
        ->and($user->tokens()->first()?->abilities)->toBe(['posts.read']);

    $token = (string) $response->json('token');
    $post = Post::factory()->create();

    // `posts.write` не выдан: POST-эндпоинт закрыт по ability.
    $this->withToken($token)
        ->postJson('/api/v1/posts/'.$post->ulid.'/favorite')
        ->assertForbidden();

    // `dmail` тоже не выдан.
    $this->withToken($token)->getJson('/api/v1/dmails')->assertForbidden();
});

test('a user without two-factor still gets the full ability set', function () {
    $user = User::factory()->create([
        'email' => 'no-two-factor-api@example.com',
        'password' => Hash::make('secret-password'),
    ]);
    $user->assignRole('user');

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-password',
    ])->assertCreated();

    expect($response->json('abilities'))->toBe([
        'posts.read',
        'posts.write',
        'tags.write',
        'notes.write',
        'dmail',
    ]);
});
