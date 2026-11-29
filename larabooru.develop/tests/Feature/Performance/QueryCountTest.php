<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Support\Facades\DB;

/**
 * B14/B17 (волна 4): число запросов на ленте и на странице поста не должно
 * расти с количеством постов.
 *
 * До правок `PostResource` делал по 1–3 запроса на каждый пост: `MediaUrl`
 * тянул `post_files` (preview/sample/original) и `is_favorited` — `favorites`.
 * Теперь связи предзагружаются (`Post::withCardRelations`), а `MediaUrl`
 * использует `loadMissing`, поэтому счётчик запросов примерно постоянен.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

/** Считает SQL-запросы, выполненные внутри колбэка. */
function countQueries(Closure $callback): int
{
    $count = 0;

    DB::listen(static function () use (&$count): void {
        $count++;
    });

    $callback();

    return $count;
}

/** Пост с превью/сэмплом — как настоящая карточка в ленте. */
function postWithMedia(): Post
{
    $post = Post::factory()->create();

    PostFile::factory()->preview()->create(['post_id' => $post->getKey()]);
    PostFile::factory()->sample()->create(['post_id' => $post->getKey()]);

    return $post;
}

test('posts feed issues a constant number of queries', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('user');

    $smallFeed = collect(range(1, 5))->map(fn (): Post => postWithMedia());
    $smallFeed->each(fn (Post $post) => $post->favorites()->create(['user_id' => $user->getKey()]));

    // Прогрев кэшей настроек/переводов: иначе первый замер ловит разовые запросы.
    $this->get('/posts')->assertOk();

    $guestSmall = countQueries(fn () => $this->get('/posts')->assertOk());
    $authSmall = countQueries(fn () => $this->actingAs($user)->get('/posts')->assertOk());

    // Ещё 15 постов: 20 карточек вместо 5.
    collect(range(1, 15))->each(function () use ($user): void {
        $post = postWithMedia();
        $post->favorites()->create(['user_id' => $user->getKey()]);
    });

    $guestLarge = countQueries(fn () => $this->get('/posts')->assertOk());
    $authLarge = countQueries(fn () => $this->actingAs($user)->get('/posts')->assertOk());

    // Потолок с запасом: базовые запросы страницы, без «на каждый пост».
    expect($guestLarge)->toBeLessThan(30)
        ->and($authLarge)->toBeLessThan(40)
        // Главное: рост ленты не добавляет запрос **на каждый** пост.
        // 15 новых карточек дали бы минимум +15 при регрессе; допускаем шум.
        ->and($guestLarge - $guestSmall)->toBeLessThanOrEqual(8)
        ->and($authLarge - $authSmall)->toBeLessThanOrEqual(8);
});

test('post page does not issue per-comment or per-tag queries', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole('user');

    $post = postWithMedia();

    Comment::factory()->count(5)->create([
        'post_id' => $post->getKey(),
        'user_id' => $user->getKey(),
        'parent_id' => null,
    ]);

    $queries = countQueries(fn () => $this->get("/posts/{$post->ulid}")->assertOk());

    // Страница поста: пост + файлы + теги + комментарии (страница) + заметки +
    // история тегов + сайдбар + соседи + связанные — с запасом.
    expect($queries)->toBeLessThan(60);
});
