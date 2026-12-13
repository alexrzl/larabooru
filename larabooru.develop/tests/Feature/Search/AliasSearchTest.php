<?php

use App\Models\Post;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Services\Search\PostSearchService;

/**
 * B4 ревью 2026-12-12: поиск постов разворачивает одобренные алиасы тегов,
 * чтобы старые ссылки/закладки (`?tags=old_name`) не отдавали пустой список.
 */
function aliasSearchTag(string $name): Tag
{
    return Tag::query()->create([
        'name' => $name,
        'slug' => str_replace('_', '-', $name),
        'category' => Tag::CATEGORY_GENERAL,
    ]);
}

function aliasSearchService(): PostSearchService
{
    return app(PostSearchService::class);
}

test('search by an approved alias name finds posts with the target tag', function () {
    $target = aliasSearchTag('cat_ears');
    aliasSearchTag('nekomimi');

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => false]);

    $post = Post::factory()->withTags(['cat_ears'])->create();
    Post::factory()->withTags(['1boy'])->create();

    expect(aliasSearchService()->searchByTags(['nekomimi'])->pluck('id')->all())->toBe([$post->id]);
});

test('the search api expands an approved alias name', function () {
    $target = aliasSearchTag('cat_ears');
    aliasSearchTag('nekomimi');

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => false]);

    $post = Post::factory()->withTags(['cat_ears'])->create();

    $this->postJson('/api/v1/posts/search', ['tags' => ['nekomimi']])
        ->assertOk()
        ->assertJsonPath('data.0.id', $post->ulid);
});

test('excluded alias name excludes posts with the target tag', function () {
    $target = aliasSearchTag('cat_ears');
    aliasSearchTag('nekomimi');

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => false]);

    $keep = Post::factory()->withTags(['1girl'])->create();
    Post::factory()->withTags(['1girl', 'cat_ears'])->create();

    expect(aliasSearchService()->searchByTags(['1girl', '-nekomimi'])->pluck('id')->all())->toBe([$keep->id]);
});

test('a pending alias is not expanded by search', function () {
    $target = aliasSearchTag('cat_ears');
    aliasSearchTag('nekomimi');

    TagAlias::query()->create(['name' => 'nekomimi', 'alias_id' => $target->id, 'is_pending' => true]);

    $old = Post::factory()->withTags(['nekomimi'])->create();
    Post::factory()->withTags(['cat_ears'])->create();

    expect(aliasSearchService()->searchByTags(['nekomimi'])->pluck('id')->all())->toBe([$old->id]);
});

test('an alias cycle degrades to raw names instead of breaking search', function () {
    $a = aliasSearchTag('a_cycle');
    $b = aliasSearchTag('b_cycle');

    TagAlias::query()->create(['name' => 'a_cycle', 'alias_id' => $b->id, 'is_pending' => false]);
    TagAlias::query()->create(['name' => 'b_cycle', 'alias_id' => $a->id, 'is_pending' => false]);

    Post::factory()->withTags(['1girl'])->create();

    // Цикл — битые данные: поиск не должен падать, а ищет по сырому имени.
    expect(aliasSearchService()->searchByTags(['a_cycle'])->count())->toBe(0);
});
