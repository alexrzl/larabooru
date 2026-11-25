<?php

use App\Actions\Moderation\BanUserAction;
use App\Http\Middleware\EnsureApiAbility;
use App\Models\Ban;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Д4, С4, С6 пост-ревью 2026-11-23: бан, подтверждение e-mail, второй фактор
 * и жизненный цикл токенов Sanctum в API v1.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function apiHardenedUser(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'email' => 'hardened@example.com',
        'password' => Hash::make('secret-password'),
    ], $attributes));
}

test('a banned user cannot log in through the api', function () {
    $user = apiHardenedUser();
    Ban::query()->create(['user_id' => $user->id, 'reason' => 'spam']);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-password',
    ])->assertStatus(422)->assertJsonValidationErrors('email');

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('a banned user cannot use an already issued token', function () {
    $user = apiHardenedUser();
    $token = $user->createToken('one', ['posts.read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/auth/tokens')->assertOk();

    Ban::query()->create(['user_id' => $user->id, 'reason' => 'spam']);

    // Guard'ы кэшируются между запросами внутри теста.
    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/auth/tokens')->assertForbidden();
});

test('an unverified user cannot log in when verification is enforced', function () {
    config(['fortify.enforce_email_verification' => true]);

    $user = apiHardenedUser(['email_verified_at' => null]);

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'secret-password',
    ])->assertStatus(422)->assertJsonValidationErrors('email');
});

test('a staff token gets no admin ability when two-factor is enabled', function () {
    $moderator = User::factory()->withTwoFactor()->create([
        'email' => 'mod-2fa@example.com',
        'password' => Hash::make('secret-password'),
    ]);
    $moderator->assignRole('moderator');

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $moderator->email,
        'password' => 'secret-password',
    ])->assertCreated();

    expect($response->json('abilities'))->not->toContain('admin');
});

test('a staff token without two-factor keeps the admin ability', function () {
    $moderator = apiHardenedUser(['email' => 'mod-plain@example.com']);
    $moderator->assignRole('moderator');

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => $moderator->email,
        'password' => 'secret-password',
    ])->assertCreated();

    expect($response->json('abilities'))->toContain('admin');
});

test('banning a user revokes their tokens', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $target = apiHardenedUser();
    $target->createToken('one', ['posts.read']);

    app(BanUserAction::class)->execute($admin, $target, 'spam');

    expect($target->tokens()->count())->toBe(0);
});

test('changing the password revokes api tokens', function () {
    $user = User::factory()->create(['password' => Hash::make('old-password-1')]);
    $user->assignRole('user');
    $user->createToken('one', ['posts.read']);

    $this->actingAs($user)
        ->put('/settings/password', [
            'current_password' => 'old-password-1',
            'password' => 'new-password-1',
            'password_confirmation' => 'new-password-1',
        ])
        ->assertRedirect();

    expect($user->tokens()->count())->toBe(0);
});

test('a single token can be revoked by id', function () {
    $user = apiHardenedUser();
    $keep = $user->createToken('keep', ['posts.read']);
    $drop = $user->createToken('drop', ['posts.read']);

    $this->withToken($keep->plainTextToken)
        ->deleteJson('/api/v1/auth/tokens/'.$drop->accessToken->getKey())
        ->assertOk();

    expect($user->tokens()->count())->toBe(1)
        ->and($user->tokens()->first()?->name)->toBe('keep');
});

test('a token of another user cannot be revoked', function () {
    $user = apiHardenedUser();
    $other = apiHardenedUser(['email' => 'other@example.com']);
    $foreign = $other->createToken('foreign', ['posts.read']);
    $token = $user->createToken('mine', ['posts.read'])->plainTextToken;

    $this->withToken($token)
        ->deleteJson('/api/v1/auth/tokens/'.$foreign->accessToken->getKey())
        ->assertNotFound();

    expect($other->tokens()->count())->toBe(1);
});

test('api login is limited to five attempts per minute', function () {
    $user = apiHardenedUser();

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong',
        ])->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'wrong',
    ])->assertStatus(429);
});

/**
 * Н7 пост-ревью 2026-11-23: латентный обход `ability:*` при включённом
 * `statefulApi()`. Санктумовский `tokenCan()` без токена возвращает `true`,
 * поэтому middleware обязан отказывать сам, а не полагаться на guard.
 */
test('ability middleware fails closed when the request has no access token', function () {
    $user = apiHardenedUser();

    $request = Request::create('/api/v1/posts', 'POST');
    $request->setUserResolver(fn (): User => $user);

    expect(fn () => (new EnsureApiAbility)->handle($request, fn () => response('ok'), 'posts.write'))
        ->toThrow(HttpException::class, 'Token abilities are required');
});

test('sanctum stateful api is not enabled while abilities rely on tokens', function () {
    // Если statefulApi() включат, этот тест упадёт: сначала нужно пересмотреть
    // EnsureApiAbility и решить, как сессионные запросы получают abilities.
    expect((string) file_get_contents(base_path('bootstrap/app.php')))
        ->not->toContain('statefulApi');
});
