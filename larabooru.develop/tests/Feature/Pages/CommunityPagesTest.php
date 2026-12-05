<?php

use App\Models\Comment;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 7.6–7.9 — форум, пулы, модерация комментариев и заметок.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('forum index lists topics with contract props', function () {
    ForumTopic::factory()->create(['title' => 'Hello world']);

    $this->get('/forum')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('forum/Index')
            ->hasAll(['topics.data', 'topics.meta', 'topics.links', 'can'])
            ->has('topics.data', 1)
            ->where('topics.data.0.title', 'Hello world')
            ->has('topics.data.0.creator_name')
            ->where('can.create', false));
});

test('a manager creates a topic and replies in it', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)
        ->get('/forum/create')
        ->assertRedirect('/forum?modal=create');

    $this->actingAs($admin)
        ->post('/forum', ['title' => 'New topic', 'body' => 'Opening message'])
        ->assertRedirect();

    $topic = ForumTopic::query()->firstOrFail();

    // Редактирование темы — модалка на странице темы (2026-11-26).
    $this->actingAs($admin)
        ->get("/forum/{$topic->ulid}/edit")
        ->assertRedirect("/forum/{$topic->ulid}?modal=edit");

    expect($topic->title)->toBe('New topic')
        ->and($topic->posts()->count())->toBe(1);

    $this->actingAs($admin)
        ->post("/forum/{$topic->ulid}/replies", ['body' => 'First reply'])
        ->assertRedirect();

    expect($topic->refresh()->response_count)->toBe(2)
        ->and($topic->posts()->count())->toBe(2);

    $this->get("/forum/{$topic->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('forum/Show')
            ->hasAll(['topic', 'posts', 'can'])
            ->has('posts', 2)
            ->where('posts.1.body', 'First reply')
            // Запрос идёт от админа (`actingAs` живёт весь тест) — форма ответа доступна.
            ->where('can.reply', true));
});

test('locked topic rejects replies', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $topic = ForumTopic::factory()->create(['is_locked' => true]);

    $this->actingAs($admin)
        ->post("/forum/{$topic->ulid}/replies", ['body' => 'nope'])
        ->assertForbidden();
});

test('pool pages render the contract props', function () {
    $pool = Pool::factory()->create(['name' => 'Best of 2024', 'is_public' => true]);
    $pool->posts()->attach(Post::factory()->create()->getKey(), ['sequence' => 1]);

    $this->get('/pools')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pools/Index')
            ->hasAll(['pools.data', 'pools.meta', 'pools.links', 'can'])
            ->has('pools.data', 1)
            ->has('pools.data.0.creator_name'));

    $this->get("/pools/{$pool->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pools/Show')
            ->hasAll(['pool', 'posts', 'can'])
            ->where('pool.name', 'Best of 2024')
            ->has('posts', 1)
            ->has('posts.0.children_in_pool')
            ->where('posts.0.is_variant', false)
            ->where('posts.0.parent_ulid', null)
            ->where('can.reparent', false)
            ->where('can.add_post', false));
});

test('pool page marks variants and hides a hidden parent', function () {
    $owner = User::factory()->create();
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'is_public' => true]);
    $parent = Post::factory()->create(['user_id' => $owner->id]);
    $child = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $parent->id]);
    $pool->posts()->attach([
        $parent->id => ['sequence' => 1],
        $child->id => ['sequence' => 2],
    ]);

    $this->get("/pools/{$pool->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 2)
            ->where('posts.0.id', $parent->id)
            ->where('posts.1.is_variant', true)
            ->where('posts.1.parent_ulid', $parent->ulid)
            ->where('posts.1.parent_in_pool', true));

    // Скрытого родителя не раскрываем: ULID null, членство не утверждаем.
    $hiddenParent = Post::factory()->private()->create(['user_id' => $owner->id]);
    $visibleChild = Post::factory()->create(['user_id' => $owner->id, 'parent_id' => $hiddenParent->id]);
    $hiddenPool = Pool::factory()->create(['user_id' => $owner->id, 'is_public' => true]);
    $hiddenPool->posts()->attach([
        $hiddenParent->id => ['sequence' => 1],
        $visibleChild->id => ['sequence' => 2],
    ]);

    $this->get("/pools/{$hiddenPool->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 1)
            ->where('posts.0.is_variant', true)
            ->where('posts.0.parent_ulid', null)
            ->where('posts.0.parent_in_pool', false));
});

test('a manager creates a pool', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($admin)->post('/pools', ['name' => 'My pool', 'is_public' => true])->assertRedirect();

    expect(Pool::query()->where('name', 'My pool')->exists())->toBeTrue();
});

test('pool create and edit pages redirect into modal urls', function () {
    $admin = tap(User::factory()->create())->assignRole('admin');
    $pool = Pool::factory()->create(['user_id' => $admin->id, 'is_public' => false]);

    $this->actingAs($admin)
        ->get('/pools/create')
        ->assertRedirect('/pools?modal=create');

    $this->actingAs($admin)
        ->get("/pools/{$pool->ulid}/edit")
        ->assertRedirect("/pools/{$pool->ulid}?modal=edit");
});

test('pool modal urls keep the page props and the edit redirect is authorized', function () {
    $owner = tap(User::factory()->create())->assignRole('admin');
    $pool = Pool::factory()->create(['user_id' => $owner->id, 'is_public' => false]);

    $this->actingAs(User::factory()->create())
        ->get("/pools/{$pool->ulid}/edit")
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/pools?modal=create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pools/Index')
            ->hasAll(['pools.data', 'pools.meta', 'pools.links', 'can']));

    $this->actingAs($owner)
        ->get("/pools/{$pool->ulid}?modal=edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pools/Show')
            ->where('can.update', true)
            ->where('pool.name', $pool->name));
});

test('private pool is hidden from guests', function () {
    $pool = Pool::factory()->create(['is_public' => false]);

    $this->get("/pools/{$pool->ulid}")->assertForbidden();
});

test('comment moderation page is staff only and toggles spam', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $admin = tap(User::factory()->create())->assignRole('admin');
    $post = Post::factory()->create();
    $comment = Comment::factory()->create(['post_id' => $post->id, 'is_spam' => false]);

    $this->actingAs($user)->get('/comments')->assertForbidden();

    $this->actingAs($admin)
        ->get('/comments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('comments/Index')
            ->hasAll(['comments.data', 'comments.meta', 'comments.links', 'can'])
            ->where('can.moderate', true)
            // Ссылка на пост со страницы модерации — готовая `post_url`
            // по правилу D-1 (публичный активный пост — `/posts/{id}`).
            ->where('comments.data.0.post_id', $post->id)
            ->where('comments.data.0.post_ulid', $post->ulid)
            ->where('comments.data.0.post_url', '/posts/'.$post->id));

    $this->actingAs($admin)->patch("/comments/{$comment->ulid}/moderate")->assertRedirect();

    expect($comment->refresh()->is_spam)->toBeTrue();
});

test('note moderation page is staff only', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $admin = tap(User::factory()->create())->assignRole('admin');
    $post = Post::factory()->create();
    Note::factory()->create(['post_id' => $post->id]);

    $this->actingAs($user)->get('/notes')->assertForbidden();

    $this->actingAs($admin)
        ->get('/notes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('notes/Index')
            ->hasAll(['notes.data', 'notes.meta', 'notes.links', 'can'])
            ->has('notes.data', 1)
            // Ссылка на пост — готовая `post_url` (D-1), а не `post_id`.
            ->where('notes.data.0.post_id', $post->id)
            ->where('notes.data.0.post_ulid', $post->ulid)
            ->where('notes.data.0.post_url', '/posts/'.$post->id));
});
