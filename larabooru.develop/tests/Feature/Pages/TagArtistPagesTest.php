<?php

use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\Post;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * AI-Фаза 7.4/7.5 — страницы тегов и художников (props по docs/props-contract.md).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('tags index renders contract props with filters', function () {
    Tag::factory()->create(['name' => '1girl', 'category' => Tag::CATEGORY_GENERAL, 'post_count' => 5]);
    Tag::factory()->create(['name' => 'blue_hair', 'category' => Tag::CATEGORY_GENERAL, 'post_count' => 1]);

    $this->get('/tags?search=1girl&category=general&sort=post_count')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Index')
            ->hasAll(['tags.data', 'tags.meta', 'tags.links', 'categories', 'filters', 'can'])
            ->where('filters.search', '1girl')
            ->where('filters.category', 'general')
            ->where('filters.sort', 'post_count')
            ->where('filters.trashed', false)
            ->where('can.manage_tags', false)
            ->has('tags.data', 1)
            ->where('tags.data.0.name', '1girl')
            ->where('tags.data.0.trashed', false)
            ->has('categories', 5)
            ->has('categories.0', fn (Assert $category) => $category->hasAll(['value', 'label']))
            ->has('tags.meta', fn (Assert $meta) => $meta->hasAll(['current_page', 'last_page', 'per_page', 'total'])));
});

test('staff can list deleted tags to restore them in bulk', function () {
    $moderator = tap(User::factory()->create())->assignRole('moderator');
    $deleted = Tag::factory()->create(['name' => 'deleted_one', 'slug' => 'deleted_one']);
    $deleted->delete();

    $this->actingAs($moderator)
        ->get('/tags?trashed=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Index')
            ->where('filters.trashed', true)
            ->has('tags.data', 1)
            ->where('tags.data.0.name', 'deleted_one')
            ->where('tags.data.0.trashed', true));
});

test('guests cannot see deleted tags even with the flag', function () {
    $deleted = Tag::factory()->create();
    $deleted->delete();

    $this->get('/tags?trashed=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Index')
            ->where('filters.trashed', false)
            ->has('tags.data', 0));
});

test('tags index sorts by post count', function () {
    Tag::factory()->create(['name' => 'rare_tag', 'post_count' => 1]);
    Tag::factory()->create(['name' => 'popular_tag', 'post_count' => 100]);

    $this->get('/tags?sort=post_count')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('tags.data.0.name', 'popular_tag')
            ->where('tags.data.1.name', 'rare_tag'));
});

test('tag page shows posts, aliases and implications', function () {
    $tag = Tag::factory()->create(['name' => '1girl', 'post_count' => 1]);
    $consequent = Tag::factory()->create(['name' => 'solo']);

    TagAlias::factory()->create(['name' => '1girls', 'alias_id' => $tag->id]);
    TagImplication::factory()->create(['predicate_id' => $tag->id, 'consequent_id' => $consequent->id]);
    Post::factory()->withTags(['1girl'])->create();

    $this->get("/tags/{$tag->slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Show')
            ->hasAll(['tag', 'posts', 'aliases', 'implications', 'relatedTags', 'can'])
            ->where('tag.name', '1girl')
            ->has('posts', 1)
            ->has('aliases', 1)
            ->has('aliases.0', fn (Assert $alias) => $alias
                ->hasAll(['id', 'name', 'alias_id', 'alias_name', 'is_pending', 'reason', 'created_at']))
            ->has('implications', 1)
            ->has('implications.0', fn (Assert $implication) => $implication
                ->hasAll(['id', 'predicate_id', 'consequent_id', 'predicate_name', 'consequent_name', 'is_pending', 'reason', 'created_at'])));
});

test('tag edit is available to tag managers only', function () {
    $tag = Tag::factory()->create();
    $user = tap(User::factory()->create())->assignRole('user');
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($user)->get("/tags/{$tag->slug}/edit")->assertForbidden();

    // Редактирование тега — модалка на странице тега (2026-11-26).
    $this->actingAs($admin)
        ->get("/tags/{$tag->slug}/edit")
        ->assertRedirect("/tags/{$tag->slug}?modal=edit");

    $this->actingAs($admin)
        ->get("/tags/{$tag->slug}?modal=edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Show')
            ->hasAll(['tag', 'categories', 'can'])
            ->where('can.edit', true));
});

test('alias and implication pages let users propose but approve only staff', function () {
    $user = tap(User::factory()->create())->assignRole('user');
    $admin = tap(User::factory()->create())->assignRole('admin');

    // Предлагать алиасы/импликации может любой пользователь, утверждать — стафф.
    $this->actingAs($user)
        ->get('/tags/aliases')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Aliases')
            ->hasAll(['aliases', 'tagOptions', 'can'])
            ->where('can.create', true)
            ->where('can.approve', false));

    $this->actingAs($user)
        ->get('/tags/implications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Implications')
            ->where('can.approve', false));

    $this->actingAs($admin)
        ->get('/tags/aliases')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Aliases')
            ->where('can.approve', true));

    $this->actingAs($admin)
        ->get('/tags/implications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tags/Implications')
            ->hasAll(['implications', 'tagOptions', 'can'])
            ->where('can.approve', true));
});

test('artists index lists artists with search', function () {
    Artist::factory()->create(['name' => 'alice_artist']);
    Artist::factory()->create(['name' => 'bob_artist']);

    $this->get('/artists?search=alice')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('artists/Index')
            ->hasAll(['artists.data', 'artists.meta', 'artists.links', 'filters', 'can'])
            ->where('filters.search', 'alice')
            ->has('artists.data', 1)
            ->where('artists.data.0.name', 'alice_artist'));
});

test('artist page shows urls and posts by artist tag', function () {
    $artist = Artist::factory()->create(['name' => 'alice_artist']);
    ArtistUrl::factory()->create(['artist_id' => $artist->id, 'url' => 'https://example.com/alice']);
    Post::factory()->withTags(['alice_artist'])->create();

    $this->get("/artists/{$artist->ulid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('artists/Show')
            ->hasAll(['artist', 'urls', 'posts', 'can'])
            ->where('artist.name', 'alice_artist')
            ->has('urls', 1)
            ->where('urls.0.url', 'https://example.com/alice')
            ->has('posts', 1)
            ->where('can.edit', false));
});

test('artist edit requires artists.manage', function () {
    $artist = Artist::factory()->create();
    $user = tap(User::factory()->create())->assignRole('user');
    $admin = tap(User::factory()->create())->assignRole('admin');

    $this->actingAs($user)->get("/artists/{$artist->ulid}/edit")->assertForbidden();

    // Форма редактирования — модалка на странице художника (2026-11-26).
    $this->actingAs($admin)
        ->get("/artists/{$artist->ulid}/edit")
        ->assertRedirect("/artists/{$artist->ulid}?modal=edit");

    $this->actingAs($admin)
        ->get("/artists/{$artist->ulid}?modal=edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('artists/Show')
            ->hasAll(['artist', 'urls', 'posts', 'can'])
            ->where('can.edit', true));
});
