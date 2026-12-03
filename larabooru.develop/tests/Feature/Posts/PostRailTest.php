<?php

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Services\Posts\PostRailService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Полоса пула и родство на странице поста (волна 9, батч 9.1).
 *
 * Проверяем контракт props из docs/design/pools/SPEC.md §6: окно ±12, позиция и
 * всего по видимым постам, соседи ‹ ›, чипы пулов, родитель/дети/«ещё варианты».
 * Видимость — `Post::visibleTo()` (как на странице пула), поэтому гость не видит
 * explicit/private посты даже внутри публичного пула.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function railPost(): Post
{
    return Post::factory()->create(['rating' => 'safe']);
}

/**
 * @param  list<Post>  $posts
 */
function railPoolWith(array $posts): Pool
{
    $pool = Pool::factory()->create();

    foreach ($posts as $index => $post) {
        $pool->posts()->attach($post->id, ['sequence' => $index + 1]);
    }

    return $pool;
}

test('post in a pool gets its window, position and neighbours', function () {
    $posts = array_map('railPost', range(1, 5));
    $pool = railPoolWith($posts);
    $current = $posts[2];

    $this->actingAs(User::factory()->create())
        ->get('/posts/'.$current->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('posts/Show')
            ->where('pool.ulid', $pool->ulid)
            ->where('pool.position', 3)
            ->where('pool.total', 5)
            ->has('pool.posts', 5)
            ->where('pool.posts.2.is_current', true)
            ->where('pool.posts.0.is_current', false)
            ->where('pool.prev.id', $posts[1]->id)
            ->where('pool.next.id', $posts[3]->id)
            ->has('pools', 1)
            ->where('pools.0.ulid', $pool->ulid)
            ->where('pools.0.name', $pool->name));
});

test('window is limited to 25 posts around the current one', function () {
    $posts = array_map('railPost', range(1, 40));
    railPoolWith($posts);

    $this->actingAs(User::factory()->create())
        ->get('/posts/'.$posts[19]->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool.position', 20)
            ->where('pool.total', 40)
            ->has('pool.posts', 25)
            ->where('pool.posts.0.id', $posts[7]->id)
            ->where('pool.posts.24.id', $posts[31]->id));
});

test('pool query parameter picks the pool and keeps both for chips', function () {
    $post = railPost();
    $first = railPoolWith([$post]);
    $second = railPoolWith([$post]);

    $this->actingAs(User::factory()->create())
        ->get('/posts/'.$post->id.'?pool='.$second->ulid)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool.ulid', $second->ulid)
            ->has('pools', 2)
            ->where('pools.0.ulid', $first->ulid)
            ->where('pools.1.ulid', $second->ulid));
});

test('guest sees only visible posts of the pool', function () {
    $safe = railPost();
    $explicit = Post::factory()->create(['rating' => 'explicit']);
    $private = Post::factory()->private()->create(['rating' => 'safe']);
    railPoolWith([$safe, $explicit, $private]);

    $this->get('/posts/'.$safe->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool.total', 1)
            ->has('pool.posts', 1)
            ->where('pool.posts.0.id', $safe->id)
            ->where('pool.position', 1)
            ->where('pool.prev', null)
            ->where('pool.next', null));
});

test('post without a pool and kinship has no rail props', function () {
    $post = railPost();

    $this->actingAs(User::factory()->create())
        ->get('/posts/'.$post->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool', null)
            ->where('pools', [])
            ->where('kinship', null));
});

test('kinship reports parent, children and sibling count', function () {
    $parent = railPost();
    $parent->forceFill(['has_children' => true])->save();

    $current = Post::factory()->create(['rating' => 'safe', 'parent_id' => $parent->id]);
    $sibling = Post::factory()->create(['rating' => 'safe', 'parent_id' => $parent->id]);

    $viewer = User::factory()->create();

    $this->actingAs($viewer)
        ->get('/posts/'.$current->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kinship.parent.id', $parent->id)
            ->where('kinship.siblings_count', 1)
            ->where('kinship.children_total', 0)
            ->has('kinship.children', 0));

    $this->actingAs($viewer)
        ->get('/posts/'.$parent->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kinship.parent', null)
            ->where('kinship.children_total', 2)
            ->has('kinship.children', 2)
            ->where('kinship.siblings_count', 0));
});

test('unknown pool ulid falls back to the first available pool', function () {
    $post = railPost();
    $first = railPoolWith([$post]);
    railPoolWith([$post]);

    $this->actingAs(User::factory()->create())
        ->get('/posts/'.$post->id.'?pool=not-a-pool')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool.ulid', $first->ulid)
            ->has('pools', 2));
});

test('private pool is visible to its author and hidden from strangers', function () {
    $author = User::factory()->create();
    $author->assignRole('user');

    $post = railPost();
    $pool = Pool::factory()->private()->create(['user_id' => $author->id]);
    $pool->posts()->attach($post->id, ['sequence' => 1]);

    $this->actingAs($author)
        ->get('/posts/'.$post->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool.ulid', $pool->ulid)
            ->has('pools', 1));

    $this->actingAs(User::factory()->create())
        ->get('/posts/'.$post->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool', null)
            ->where('pools', []));
});

test('unlisted post stays in the pool and links by ulid', function () {
    $public = railPost();
    $unlisted = Post::factory()->unlisted()->create(['rating' => 'safe']);
    railPoolWith([$public, $unlisted]);

    $this->get('/posts/'.$public->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pool.total', 2)
            ->has('pool.posts', 2)
            // Публичный — числовой адрес, unlisted — ULID (числовой дал бы 404).
            ->where('pool.posts.0.url', '/posts/'.$public->id)
            ->where('pool.posts.1.url', '/posts/'.$unlisted->ulid)
            // Сосед-стрелка тоже идёт по каноническому url (D-1).
            ->where('pool.next.url', '/posts/'.$unlisted->ulid));
});

test('unlisted parent is linked by ulid', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');

    $parent = Post::factory()->unlisted()->create(['user_id' => $owner->id, 'rating' => 'safe']);
    $child = Post::factory()->create([
        'user_id' => $owner->id,
        'rating' => 'safe',
        'parent_id' => $parent->id,
    ]);

    // Ссылка на родителя строится по каноническому `url` (D-1): для unlisted —
    // ULID, иначе числовой адрес дал бы 404.
    $this->actingAs($owner)
        ->get('/posts/'.$child->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kinship.parent.url', '/posts/'.$parent->ulid));
});

test('hidden parent is not exposed but siblings still counted', function () {
    $owner = User::factory()->create();
    $owner->assignRole('user');

    $parent = Post::factory()->private()->create([
        'user_id' => $owner->id,
        'rating' => 'safe',
    ]);

    $current = Post::factory()->create(['rating' => 'safe', 'parent_id' => $parent->id]);
    Post::factory()->create(['rating' => 'safe', 'parent_id' => $parent->id]);

    $this->get('/posts/'.$current->id)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kinship.parent', null)
            ->where('kinship.siblings_count', 1));
});

test('rail adds no queries per thumbnail', function () {
    $smallPosts = array_map('railPost', range(1, 5));
    railPoolWith($smallPosts);

    $bigPosts = array_map('railPost', range(1, 40));
    railPoolWith($bigPosts);

    $service = app(PostRailService::class);
    $viewer = User::factory()->create();

    $request = static function (Post $post, User $viewer): Request {
        $request = Request::create('/posts/'.$post->id);
        $request->setUserResolver(static fn (): User => $viewer);

        return $request;
    };

    $queryCount = function (Post $post) use ($service, $viewer, $request): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $service->pool($post, $request($post, $viewer));
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    // Прогрев: первый вызов тянет кэш spatie (permissions/roles) — это не стоимость
    // миниатюр, поэтому меряем после него.
    $service->pool($smallPosts[0], $request($smallPosts[0], $viewer));

    // Окно на 25 постов не должно стоить дороже окна на 5: превью берутся
    // пачкой (whereIn + eager-load files), а не по одному запросу на миниатюру.
    $bigCount = $queryCount($bigPosts[19]);
    $smallCount = $queryCount($smallPosts[2]);

    expect($bigCount)->toBe($smallCount);
    // Бюджет полосы: пулы поста + id окна + посты окна + их файлы.
    expect($bigCount)->toBeLessThanOrEqual(5);
});
