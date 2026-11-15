<?php

use App\Models\Post;
use App\Services\Search\PostSearchService;

/**
 * ФАЗА 4.1 — поиск постов: теги (булева логика), полнотекст, комбинированный
 * (TZ_DEVELOPER.md 4.1, docs/dev-phase-04.md).
 */
beforeEach(function () {
    $this->service = app(PostSearchService::class);
});

test('search by tags requires all plain tags', function () {
    $matching = Post::factory()->withTags(['1girl', 'cat_ears'])->create();
    Post::factory()->withTags(['1girl', 'blue_eyes'])->create();
    Post::factory()->withTags(['1boy'])->create();

    $ids = $this->service->searchByTags(['1girl', 'cat_ears'])->pluck('id')->all();

    expect($ids)->toBe([$matching->id]);
});

test('search by tags supports plus and minus prefixes', function () {
    $keep = Post::factory()->withTags(['1girl', 'cat_ears'])->create();
    $excluded = Post::factory()->withTags(['1girl', 'cat_ears', 'guro'])->create();
    Post::factory()->withTags(['1girl', 'solo'])->create();

    $ids = $this->service->searchByTags(['+1girl', '-guro'])->pluck('id')->all();

    expect($ids)->toContain($keep->id)
        ->and($ids)->not->toContain($excluded->id)
        ->and($ids)->toHaveCount(2);
});

test('tag search normalizes case and spaces', function () {
    $post = Post::factory()->withTags(['cat_ears'])->create();

    expect($this->service->parseTags([' Cat Ears ', '-GURO', '+', '']))->toBe([
        'required' => ['cat_ears'],
        'excluded' => ['guro'],
    ])
        ->and($this->service->searchByTags(['Cat Ears'])->pluck('id')->all())->toBe([$post->id]);
});

test('search by tags ignores private and non-active posts', function () {
    $public = Post::factory()->withTags(['1girl'])->create();
    Post::factory()->withTags(['1girl'])->private()->create();
    Post::factory()->withTags(['1girl'])->pending()->create();

    expect($this->service->searchByTags(['1girl'])->pluck('id')->all())->toBe([$public->id]);
});

test('fulltext search finds posts by source and ignores tsquery operators', function () {
    $post = Post::factory()->create([
        'tags_string' => '1girl',
        'source' => 'https://example.com/artwork',
    ]);
    Post::factory()->create(['tags_string' => '1boy', 'source' => null]);

    expect($this->service->searchFulltext('example')->pluck('id')->all())->toBe([$post->id])
        ->and($this->service->searchFulltext("example & | ! '")->pluck('id')->all())->toBe([$post->id])
        ->and($this->service->searchFulltext('   ')->count())->toBe(0)
        ->and($this->service->searchFulltext('!!!')->count())->toBe(0);
});

test('combined search applies tags and fulltext together', function () {
    $match = Post::factory()->withTags(['1girl', 'cat_ears'])->create(['source' => 'https://example.com/a']);
    Post::factory()->withTags(['1girl', 'cat_ears'])->create(['source' => 'https://other.test/b']);
    Post::factory()->withTags(['1boy'])->create(['source' => 'https://example.com/c']);

    $ids = $this->service->searchCombined(['1girl'], 'example')->pluck('id')->all();

    expect($ids)->toBe([$match->id]);
});
