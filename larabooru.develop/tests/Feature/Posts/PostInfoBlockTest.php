<?php

use App\Models\Post;
use App\Models\PostFile;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;

/**
 * Блок информации/опций на странице поста (2026-11-27): скачивание, переходы.
 */
beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

function infoUser(): User
{
    $user = User::factory()->create();
    $user->assignRole('user');

    return $user;
}

function infoPost(string $rating = 'safe', string $ext = 'png'): Post
{
    $post = Post::factory()->create([
        'user_id' => infoUser()->id,
        'rating' => $rating,
        'file_ext' => $ext,
        'file_size' => 1000,
        'width' => 800,
        'height' => 600,
    ]);

    PostFile::query()->create([
        'post_id' => $post->getKey(),
        'type' => PostFile::TYPE_ORIGINAL,
        'disk' => 'media',
        'path' => 'originals/'.$post->md5.'/'.$post->md5.'.'.$ext,
        'width' => 800,
        'height' => 600,
        'size' => 1000,
        'created_at' => now(),
    ]);

    return $post;
}

test('png post offers jpg larger version and png download', function () {
    $post = infoPost('safe', 'png');

    PostFile::query()->create([
        'post_id' => $post->getKey(),
        'type' => PostFile::TYPE_ORIGINAL_JPG,
        'disk' => 'media',
        'path' => 'originals/'.$post->md5.'/'.$post->md5.'.jpg',
        'width' => 800,
        'height' => 600,
        'size' => 400,
        'created_at' => now(),
    ]);

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];
    $downloads = $props['post']['downloads'];

    expect($downloads['full']['format'])->toBe('jpg');
    expect($downloads['full']['size'])->toBe(400);
    expect($downloads['full']['url'])->toContain('.jpg');
    expect($downloads['png']['url'])->toContain('.png');
});

test('non-png post has no png download', function () {
    $post = infoPost('safe', 'jpg');

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];

    expect($props['post']['downloads']['png'])->toBeNull();
    expect($props['post']['downloads']['full']['format'])->toBe('jpg');
});

test('neighbors respect the current rating filter', function () {
    $first = infoPost('safe');
    $middle = infoPost('safe');
    $explicit = infoPost('explicit');

    $props = $this->get("/posts/{$middle->ulid}?rating=safe")->viewData('page')['props'];
    $neighbors = $props['neighbors'];

    // Соседи только из safe: explicit в навигацию не попадает.
    expect(array_filter([$neighbors['prev']['ulid'] ?? null, $neighbors['next']['ulid'] ?? null]))
        ->not->toContain($explicit->ulid);
    expect($props['searchLabel'])->toContain('safe');
});

test('direct link falls back to the post rating in pagination', function () {
    $post = infoPost('safe');

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];

    expect($props['searchLabel'])->toContain('safe');

    if ($props['neighbors']['next'] !== null) {
        expect($props['neighbors']['next']['url'])->toContain('rating=safe');
    }
});

test('post props contain author and tag-aware search label', function () {
    $post = infoPost();
    $post->update(['tags_array' => ['1girl'], 'tags_string' => '1girl']);

    $props = $this->get("/posts/{$post->ulid}?tags=1girl&rating=safe")->viewData('page')['props'];

    expect($props['post']['user'])->not->toBeNull();
    expect($props['post']['user']['name'])->not->toBe('');
    expect($props['searchLabel'])->toContain('1girl');
    expect($props['searchLabel'])->toContain('safe');
});

test('neighbor links keep the search query', function () {
    $first = infoPost('safe');
    $middle = infoPost('safe');
    $last = infoPost('safe');

    $props = $this->get("/posts/{$middle->ulid}?rating=safe&sort=newest")->viewData('page')['props'];

    foreach ([$props['neighbors']['prev'], $props['neighbors']['next']] as $neighbor) {
        expect($neighbor)->not->toBeNull();
        expect($neighbor['url'])->toContain('rating=safe');
        // Регресс 2026-11-29: `first(['ulid'])` не выбирал `id`, и `getKey()`
        // давал пустую строку — ссылка вела на `/posts/?rating=safe` (список),
        // а не на соседний пост.
        expect($neighbor['url'])->toMatch('#^/posts/\d+\?#');
    }

    $targets = array_values(array_filter([
        $props['neighbors']['prev']['url'] ?? null,
        $props['neighbors']['next']['url'] ?? null,
    ]));

    // Соседи — именно крайние посты, а не список и не сам текущий пост.
    $allowed = ['/posts/'.$first->getKey(), '/posts/'.$last->getKey()];

    foreach ($targets as $url) {
        expect($allowed)->toContain(explode('?', $url)[0]);
    }

    expect($targets)->toHaveCount(2);
});

test('post page keeps sidebar tag statistics global', function () {
    $tag = Tag::query()->create(['name' => 'info_tag', 'slug' => 'info-tag', 'category' => Tag::CATEGORY_GENERAL, 'post_count' => 5]);
    $post = infoPost();
    $post->tags()->attach($tag->getKey());

    // Ещё два поста с тем же тегом: статистика должна показывать 3, а не 1.
    foreach ([1, 2] as $ignored) {
        $other = infoPost();
        $other->tags()->attach($tag->getKey());
    }

    $post->update(['tags_array' => ['info_tag'], 'tags_string' => 'info_tag']);

    $props = $this->get("/posts/{$post->ulid}")->viewData('page')['props'];
    $tags = collect($props['sidebarTags']['page'])->flatMap(fn (array $group): array => $group['tags']);

    expect($tags->firstWhere('name', 'info_tag')['count'])->toBe(3);
});
