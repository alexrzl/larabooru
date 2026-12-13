<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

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

test('login limit follows the security config', function () {
    config(['security.rate_limits.login_per_minute' => 2]);

    $user = User::factory()->create(['email' => 'configured-limit@example.com', 'password' => Hash::make('secret-password')]);

    for ($attempt = 0; $attempt < 2; $attempt++) {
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

// С5 пост-ревью 2026-11-23: у веб-интеракций не было лимитов вовсе —
// спам забивал очередь модерации. Пороги по аналогии с комментариями (20/час).
test('new web interactivity limiters are registered with expected thresholds', function () {
    $user = User::factory()->create();

    $expectations = [
        'dmail' => [60, 3600],
        'note' => [20, 3600],
        'forum-reply' => [20, 3600],
        'tag-alias' => [10, 3600],
        'tag-implication' => [10, 3600],
        'flag' => [20, 3600],
        'users-search' => [120, 60],
    ];

    foreach ($expectations as $name => [$maxAttempts, $decaySeconds]) {
        $request = Request::create('/posts', 'POST');
        $request->setUserResolver(fn () => $user);

        $limit = rateLimiterFor($name, $request);

        expect($limit->maxAttempts)->toBe($maxAttempts, "лимитер {$name}")
            ->and($limit->decaySeconds)->toBe($decaySeconds, "лимитер {$name}");
    }
});

test('flagging a post returns 429 after the hourly limit', function () {
    RateLimiter::clear('flag');

    $user = tap(User::factory()->create())->assignRole('user');
    $post = Post::factory()->create();

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $this->actingAs($user)->post("/posts/{$post->ulid}/flag", ['reason' => 'spam '.$attempt]);
    }

    $this->actingAs($user)
        ->post("/posts/{$post->ulid}/flag", ['reason' => 'one more'])
        ->assertStatus(429);
});

// Регистрация лимитера без подключения к маршруту ничего не даёт: проверяем,
// что каждый новый лимитер реально висит на своих маршрутах (web и API).
test('every new interactivity limiter is attached to its routes', function () {
    $routes = [
        'posts.flag' => 'flag',
        'dmails.store' => 'dmail',
        'notes.store' => 'note',
        'forum.replies.store' => 'forum-reply',
        'tag-aliases.store' => 'tag-alias',
        'tag-implications.store' => 'tag-implication',
        'users.search' => 'users-search',
        'api.posts.flag' => 'flag',
        'api.notes.store' => 'note',
        'api.forum.replies.store' => 'forum-reply',
        'api.tag-aliases.store' => 'tag-alias',
        'api.tag-implications.store' => 'tag-implication',
    ];

    foreach ($routes as $name => $limiter) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull("маршрут {$name}");

        expect(in_array("throttle:{$limiter}", $route->gatherMiddleware(), true))
            ->toBeTrue("маршрут {$name} без throttle:{$limiter}");
    }
});
