<?php

use App\Models\AppSetting;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Теги сайдбара: клик добавляет тег к отбору, выбранные помечены (2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('user');

    Tag::query()->create(['name' => 'alpha', 'slug' => 'alpha', 'category' => Tag::CATEGORY_GENERAL]);
    Tag::query()->create(['name' => 'beta', 'slug' => 'beta', 'category' => Tag::CATEGORY_GENERAL]);

    Post::factory()->create([
        'user_id' => $user->id,
        'tags_array' => ['alpha', 'beta'],
        'tags_string' => 'alpha beta',
    ]);
});

test('sidebar tag link keeps current selection and appends a tag', function () {
    $props = $this->get('/posts?tags=alpha')->viewData('page')['props'];

    $tags = collect($props['sidebarTags']['page'])->flatMap(fn (array $group): array => $group['tags']);

    $alpha = $tags->firstWhere('name', 'alpha');
    $beta = $tags->firstWhere('name', 'beta');

    expect($alpha['selected'])->toBeTrue();
    // Клик по выбранному тегу убирает его из отбора.
    expect($alpha['href'])->toBe('/posts');

    expect($beta['selected'])->toBeFalse();
    expect(urldecode($beta['href']))->toContain('tags=alpha beta');
});

test('tag carries only, include and exclude links', function () {
    $props = $this->get('/posts?tags=alpha')->viewData('page')['props'];

    $beta = collect($props['sidebarTags']['page'])
        ->flatMap(fn (array $group): array => $group['tags'])
        ->firstWhere('name', 'beta');

    expect(urldecode($beta['only_href']))->toBe('/posts?tags=beta');
    expect(urldecode($beta['include_href']))->toBe('/posts?tags=alpha beta');
    expect(urldecode($beta['exclude_href']))->toBe('/posts?tags=alpha -beta');
    expect($beta['excluded'])->toBeFalse();
});

test('excluded tag is flagged and its exclude link brings it back', function () {
    $props = $this->get('/posts?tags=alpha -beta')->viewData('page')['props'];

    $tags = collect($props['sidebarTags']['page'])->flatMap(fn (array $group): array => $group['tags']);
    $beta = $tags->firstWhere('name', 'beta');

    expect($beta['excluded'])->toBeTrue();
    expect($beta['selected'])->toBeFalse();
    expect(urldecode($beta['exclude_href']))->toBe('/posts?tags=alpha');
});

test('negative tag removes matching posts from the list', function () {
    $this->get('/posts?tags=alpha -beta')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('posts.data', 0)
            ->where('filters.tags', 'alpha -beta'));

    $this->get('/posts?tags=alpha')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('posts.data', 1));
});

test('popular block also carries href and selected', function () {
    AppSetting::set('sidebar_tags_popular', '1');

    $props = $this->get('/posts?tags=alpha')->viewData('page')['props'];
    $popular = collect($props['sidebarTagsGlobal']['popular']);

    expect($popular)->not->toBeEmpty();
    expect($popular->firstWhere('name', 'alpha')['selected'])->toBeTrue();
    expect($popular->firstWhere('name', 'beta')['selected'])->toBeFalse();
});
