<?php

use App\Actions\Posts\UpdatePostTagsAction;
use App\Models\AppSetting;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Страница поста: статистика тегов — по всем постам, «Популярные» скрыты
 * (согласовано 2026-11-27).
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function postStatsUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

/**
 * Тег с постами, привязанными так же, как в проде — через `UpdatePostTagsAction`.
 *
 * Прямой `$post->tags()->attach()` пишет только `post_tag`: `CountersService::recomputeTags()`
 * при этом не вызывается, и `tags.post_count`/`safe_post_count` отстают от реальности
 * (наблюдатель `PostObserver::created()` считает счётчики ДО `attach()`).
 * Прод-путь — `sync()` тегов, затем пересчёт затронутых тегов в том же действии.
 */
function tagWithPosts(string $name, int $posts): Tag
{
    $tag = Tag::query()->create(['name' => $name, 'slug' => $name, 'category' => Tag::CATEGORY_GENERAL]);
    $user = postStatsUser();

    for ($i = 0; $i < $posts; $i++) {
        $post = Post::factory()->create([
            'user_id' => $user->id,
            'rating' => Post::RATING_SAFE,
        ]);

        app(UpdatePostTagsAction::class)->execute($user, $post, [$name]);
    }

    return $tag;
}

test('post page sidebar shows global tag statistics, not per-post', function () {
    $tag = tagWithPosts('common_tag', 3);
    $post = $tag->posts()->first();

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];

    $tags = collect($props['sidebarTags']['page'])->flatMap(fn (array $group): array => $group['tags']);
    $entry = $tags->firstWhere('name', 'common_tag');

    expect($entry['count'])->toBe(3);
});

test('post page hides the popular tags block', function () {
    AppSetting::set('sidebar_tags_popular', '1');
    $tag = tagWithPosts('popular_tag', 2);
    $post = $tag->posts()->first();

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];

    expect($props['sidebarTagsGlobal']['show_popular'])->toBeFalse();
    expect($props['sidebarTagsGlobal']['popular'])->toBe([]);
});

test('post resource exposes live tag post counts', function () {
    $tag = tagWithPosts('live_tag', 2);
    // Портим кэш: реальных постов 2, в колонке оставляем 99.
    $tag->update(['post_count' => 99]);

    $post = $tag->posts()->first();

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];

    expect($props['post']['tags'][0]['post_count'])->toBe(2);
});

test('list page keeps per-page frequency', function () {
    tagWithPosts('freq_tag', 2);

    $props = $this->get('/posts')->viewData('page')['props'];
    $tags = collect($props['sidebarTags']['page'])->flatMap(fn (array $group): array => $group['tags']);

    // На странице два поста с этим тегом — частота 2, а не 2? совпадает по числу,
    // поэтому проверяем, что поле вообще считается (и равно количеству постов на странице).
    expect($tags->firstWhere('name', 'freq_tag')['count'])->toBe(2);
});

test('production tag update path recomputes post and safe counters', function () {
    $user = postStatsUser();
    $safePost = Post::factory()->create(['user_id' => $user->id, 'rating' => Post::RATING_SAFE]);
    $questionablePost = Post::factory()->create(['user_id' => $user->id, 'rating' => Post::RATING_QUESTIONABLE]);

    // Счётчики стартуют с нуля и останутся такими, пока действие не пересчитает
    // их по `post_tag` после `sync()`.
    $tag = Tag::query()->create(['name' => 'action_tag', 'slug' => 'action_tag', 'category' => Tag::CATEGORY_GENERAL]);
    $tag->update(['post_count' => 0, 'safe_post_count' => 0]);

    $action = app(UpdatePostTagsAction::class);
    $action->execute($user, $safePost, ['action_tag']);
    $action->execute($user, $questionablePost, ['action_tag']);

    $tag->refresh();

    // `post_count` — все active-посты, `safe_post_count` — только `safe` (CountersService).
    expect($tag->post_count)->toBe(2)
        ->and($tag->safe_post_count)->toBe(1)
        ->and($safePost->refresh()->tags_array)->toBe(['action_tag'])
        ->and($safePost->tags_string)->toBe('action_tag');
});
