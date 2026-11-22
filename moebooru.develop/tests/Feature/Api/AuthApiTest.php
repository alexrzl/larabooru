<?php

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * AI-Фаза 7, батч A — аутентификация API v1 (Sanctum), abilities, лимиты.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function apiUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'email' => 'api@example.com',
        'password' => Hash::make('secret-password'),
    ], $attributes));
}

test('login returns a bearer token with abilities', function () {
    $user = apiUser();

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-password',
        'device_name' => 'tests',
    ]);

    $response->assertCreated()
        ->assertJsonStructure(['token', 'token_type', 'abilities', 'user' => ['id', 'name', 'handle']])
        ->assertJsonPath('token_type', 'Bearer');

    expect($response->json('abilities'))->toContain('posts.read', 'posts.write');

    $this->assertDatabaseCount('personal_access_tokens', 1);
});

test('login rejects bad credentials', function () {
    $user = apiUser();

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong',
    ])->assertStatus(422)->assertJsonValidationErrors('email');

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('a moderator token gets the admin ability', function () {
    $moderator = tap(apiUser(['email' => 'mod@example.com']))->assignRole('moderator');

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $moderator->email,
        'password' => 'secret-password',
    ])->assertCreated();

    expect($response->json('abilities'))->toContain('admin');
});

test('tokens endpoint lists tokens for the caller only', function () {
    $user = apiUser();
    $token = $user->createToken('one', ['posts.read'])->plainTextToken;
    apiUser(['email' => 'other@example.com'])->createToken('two', ['posts.read']);

    $this->withToken($token)
        ->getJson('/api/v1/auth/tokens')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'one');
});

test('tokens endpoint requires authentication', function () {
    $this->getJson('/api/v1/auth/tokens')->assertUnauthorized();
});

test('logout revokes the current token', function () {
    $user = apiUser();
    $token = $user->createToken('one', ['posts.read'])->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

    $this->assertDatabaseCount('personal_access_tokens', 0);

    // Сбрасываем закэшированные guard'ы: контейнер живёт между запросами теста.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/auth/tokens')->assertUnauthorized();
});

test('a token works for authenticated endpoints', function () {
    $user = apiUser();
    $token = $user->createToken('one', ['posts.read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/auth/tokens')->assertOk();
});

test('public endpoints are throttled per ip', function () {
    // 60 запросов в минуту — 61-й должен вернуть 429.
    for ($i = 0; $i < 60; $i++) {
        $this->getJson('/api/v1/tags/autocomplete?q=a');
    }

    $this->getJson('/api/v1/tags/autocomplete?q=a')->assertStatus(429);
});
