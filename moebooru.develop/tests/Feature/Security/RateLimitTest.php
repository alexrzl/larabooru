<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Dev-Фаза 9.2 — rate limiting по ТЗ.
 *
 * Лимитеры: `login` 5/мин (email+IP, Fortify), `register` 3/час, `upload`
 * 10/час пользователю и 60/час стаффу, `search` 30/мин, `comment` 20/час.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function rateLimiterFor(string $name, Request $request): Limit
{
    $callback = RateLimiter::limiter($name);

    expect($callback)->not->toBeNull();

    /** @var Limit $limit */
    $limit = $callback($request);

    return $limit;
}

test('upload limit differs for users and staff', function () {
    $user = User::factory()->create();
    $moderator = tap(User::factory()->create())->assignRole('moderator');

    $request = Request::create('/posts', 'POST');
    $request->setUserResolver(fn () => $user);
    $userLimit = rateLimiterFor('upload', $request);

    $request = Request::create('/posts', 'POST');
    $request->setUserResolver(fn () => $moderator);
    $staffLimit = rateLimiterFor('upload', $request);

    expect($userLimit->maxAttempts)->toBe(10)
        ->and($userLimit->decaySeconds)->toBe(3600)
        ->and($staffLimit->maxAttempts)->toBe(60)
        ->and($staffLimit->decaySeconds)->toBe(3600);
});

test('search and comment limits match the spec', function () {
    $user = User::factory()->create();

    $request = Request::create('/posts', 'GET');
    $request->setUserResolver(fn () => $user);
    $search = rateLimiterFor('search', $request);

    $request = Request::create('/comments', 'POST');
    $request->setUserResolver(fn () => $user);
    $comment = rateLimiterFor('comment', $request);

    expect($search->maxAttempts)->toBe(30)
        ->and($search->decaySeconds)->toBe(60)
        ->and($comment->maxAttempts)->toBe(20)
        ->and($comment->decaySeconds)->toBe(3600);
});

test('login attempts are throttled after five tries', function () {
    $user = User::factory()->create(['email' => 'throttle@example.com', 'password' => Hash::make('secret-password')]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(429);
});

test('search endpoint returns 429 after the limit', function () {
    RateLimiter::clear('search');

    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->postJson('/api/v1/posts/search', [])->assertOk();
    }

    $this->postJson('/api/v1/posts/search', [])->assertStatus(429);
});

test('commenting returns 429 after the hourly limit', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->create();

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $this->actingAs($user)->post("/posts/{$post->ulid}/comments", ['body' => 'spam '.$attempt]);
    }

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/comments", ['body' => 'one more'])
        ->assertStatus(429);
});
