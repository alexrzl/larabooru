<?php

use App\Jobs\ApplyTagAliasJob;
use App\Models\Post;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Support\Tags\PostTagArrays;

/**
 * B4 ревью 2026-12-12: при применении алиаса к существующим постам
 * добавляются не только целевой тег, но и его импликации — посты через алиас
 * больше не отличаются от отредактированных руками.
 */
function aliasJobTag(string $name): Tag
{
    return Tag::query()->create([
        'name' => $name,
        'slug' => str_replace('_', '-', $name),
        'category' => Tag::CATEGORY_GENERAL,
    ]);
}

test('an alias job applies the target tag implications to moved posts', function () {
    $source = aliasJobTag('nekomimi');
    $target = aliasJobTag('cat_ears');
    $consequent = aliasJobTag('solo');

    TagImplication::query()->create([
        'predicate_id' => $target->id,
        'consequent_id' => $consequent->id,
        'is_pending' => false,
    ]);

    $post = Post::factory()->create(['rating' => Post::RATING_SAFE]);
    $post->tags()->attach($source->id);
    PostTagArrays::sync($post);

    $alias = TagAlias::query()->create([
        'name' => 'nekomimi',
        'alias_id' => $target->id,
        'is_pending' => false,
    ]);

    app()->call([new ApplyTagAliasJob($alias->id), 'handle']);

    $post->refresh();

    expect($post->tags_array)->toBe(['cat_ears', 'solo'])
        ->and($post->tags_string)->toBe('cat_ears solo')
        ->and((int) $source->refresh()->post_count)->toBe(0)
        ->and((int) $target->refresh()->post_count)->toBe(1)
        ->and((int) $consequent->refresh()->post_count)->toBe(1);
});
