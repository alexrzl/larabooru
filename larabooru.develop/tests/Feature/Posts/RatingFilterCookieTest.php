<?php

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Фильтр рейтинга запоминается в cookie `posts_rating` (2026-12-02).
 *
 * Cookie пишет JS (`document.cookie`) в открытом виде, поэтому тестовый клиент
 * отправляет её через `withUnencryptedCookie()` — так же, как браузер. Если
 * `posts_rating` убрать из `encryptCookies(except: …)`, `EncryptCookies`
 * попытается расшифровать plain-значение, обнулит cookie и рейтинг перестанет
 * применяться — тест покраснеет (как `QuickFilterCookieTest` для `posts_quick`).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function cookieRatingPost(string $rating, ?int $daysAgo = null): Post
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return Post::factory()->create([
        'user_id' => $user->id,
        'rating' => $rating,
        'created_at' => $daysAgo === null ? now() : now()->subDays($daysAgo),
    ]);
}

test('cookie rating is applied when the URL has no rating', function () {
    $this->actingAs(User::factory()->create());

    cookieRatingPost('safe');
    cookieRatingPost('explicit');

    $this->withUnencryptedCookie('posts_rating', 'safe')
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', 'safe')
            ->has('posts.data', 1)
            ->where('posts.data.0.rating', 'safe'));
});

test('empty rating in the URL clears the filter and overrides the cookie', function () {
    $this->actingAs(User::factory()->create());

    cookieRatingPost('safe');
    cookieRatingPost('explicit');

    $this->withUnencryptedCookie('posts_rating', 'safe')
        ->get('/posts?rating=')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', null)
            ->has('posts.data', 2));
});

test('explicit query rating overrides the cookie', function () {
    $this->actingAs(User::factory()->create());

    cookieRatingPost('safe');
    cookieRatingPost('explicit');

    $this->withUnencryptedCookie('posts_rating', 'safe')
        ->get('/posts?rating=explicit')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', 'explicit')
            ->has('posts.data', 1)
            ->where('posts.data.0.rating', 'explicit'));
});

test('invalid or any cookie is ignored', function (string $value) {
    $this->actingAs(User::factory()->create());

    cookieRatingPost('safe');
    cookieRatingPost('explicit');

    $this->withUnencryptedCookie('posts_rating', $value)
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', null)
            ->has('posts.data', 2));
})->with(['bogus', 'any', '']);

test('rating and quick filter cookies work together', function () {
    $this->actingAs(User::factory()->create());

    cookieRatingPost('safe', 2);
    cookieRatingPost('safe', 20);
    cookieRatingPost('explicit', 20);

    $this->withUnencryptedCookie('posts_quick', 'week')
        ->withUnencryptedCookie('posts_rating', 'safe')
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.period', 'week')
            ->where('filters.rating', 'safe')
            ->has('posts.data', 1));
});

test('guest ignores the cookie and still sees only safe posts', function () {
    cookieRatingPost('safe');
    cookieRatingPost('explicit');

    // Гость видит только `safe` (Post::guestSafe). Если бы cookie читалась,
    // сохранённый `explicit` дал бы пустой список, который нечем сбросить.
    $this->withUnencryptedCookie('posts_rating', 'explicit')
        ->get('/posts')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.rating', null)
            ->has('posts.data', 1)
            ->where('posts.data.0.rating', 'safe'));
});
