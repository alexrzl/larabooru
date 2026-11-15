<?php

use App\Models\Favorite;
use App\Models\FlaggedPostDetail;
use App\Models\Post;
use App\Models\PostFile;
use App\Models\PostFrame;
use App\Models\PostTagHistory;
use App\Models\PostVote;
use App\Models\Tag;
use App\Models\TagAlias;
use App\Models\TagImplication;
use App\Models\User;

/**
 * AI-Фаза 3, батч B: посты, медиа и теги (docs/ai-phase-03.md).
 * Для каждой модели — создание через фабрику и проверка связей.
 */
test('post belongs to user and has files, votes and favorites', function () {
    $post = Post::factory()->create();

    PostFile::factory()->for($post)->create();
    PostVote::factory()->for($post)->create();
    Favorite::factory()->for($post)->create();

    expect($post->user)->toBeInstanceOf(User::class)
        ->and($post->files)->toHaveCount(1)
        ->and($post->votes)->toHaveCount(1)
        ->and($post->favorites)->toHaveCount(1)
        ->and($post->user->posts)->toHaveCount(1);
});

test('post has a public ulid and stores tags as a native array', function () {
    $post = Post::factory()->withTags(['1girl', 'cat_ears'])->create();

    expect($post->ulid)->toHaveLength(26)
        ->and($post->fresh()->tags_array)->toBe(['1girl', 'cat_ears'])
        ->and($post->tags_string)->toBe('1girl cat_ears');
});

test('post parent and children relations work', function () {
    $parent = Post::factory()->create();
    $child = Post::factory()->create(['parent_id' => $parent->id]);

    expect($child->parent->is($parent))->toBeTrue()
        ->and($parent->children)->toHaveCount(1);
});

test('post scopes filter by status', function () {
    Post::factory()->create();
    Post::factory()->pending()->create();
    Post::factory()->flagged()->create();

    expect(Post::query()->active()->count())->toBe(1)
        ->and(Post::query()->pending()->count())->toBe(1)
        ->and(Post::query()->flagged()->count())->toBe(1);
});

test('post visibility defaults to public and listed scope excludes unlisted', function () {
    $public = Post::factory()->create();
    $unlisted = Post::factory()->unlisted()->create();
    $private = Post::factory()->private()->create();

    expect($public->visibility)->toBe(Post::VISIBILITY_PUBLIC)
        ->and($unlisted->visibility)->toBe(Post::VISIBILITY_UNLISTED)
        ->and($private->visibility)->toBe(Post::VISIBILITY_PRIVATE)
        ->and(Post::query()->listed()->count())->toBe(1);
});

test('post soft delete keeps the row', function () {
    $post = Post::factory()->create();

    $post->delete();

    expect(Post::query()->count())->toBe(0)
        ->and(Post::withTrashed()->count())->toBe(1);
});

test('post file keeps type and metadata', function () {
    $file = PostFile::factory()->preview()->create(['metadata' => ['width' => 200]]);

    expect($file->type)->toBe(PostFile::TYPE_PREVIEW)
        ->and($file->fresh()->metadata)->toBe(['width' => 200])
        ->and($file->post)->toBeInstanceOf(Post::class)
        ->and($file->getAttribute('updated_at'))->toBeNull();
});

test('post vote and favorite link user with post', function () {
    $vote = PostVote::factory()->down()->create();
    $favorite = Favorite::factory()->create();

    expect($vote->score)->toBe(-1)
        ->and($vote->user->id)->not->toBe($vote->post->user_id)
        ->and($favorite->user->favorites)->toHaveCount(1)
        ->and($favorite->post->id)->toBe($favorite->post_id);
});

test('post frame has no timestamps and belongs to post', function () {
    $frame = PostFrame::factory()->create();

    expect($frame->post)->toBeInstanceOf(Post::class)
        ->and($frame->is_active)->toBeTrue()
        ->and($frame->timestamps)->toBeFalse();
});

test('post tag history stores arrays before and after', function () {
    $history = PostTagHistory::factory()->create([
        'tags_before' => ['solo'],
        'tags_after' => ['solo', '1girl'],
    ]);

    expect($history->fresh()->tags_before)->toBe(['solo'])
        ->and($history->fresh()->tags_after)->toBe(['solo', '1girl'])
        ->and($history->post)->toBeInstanceOf(Post::class);
});

test('flagged post detail resolves by moderator', function () {
    $flag = FlaggedPostDetail::factory()->resolved()->create();

    expect($flag->is_resolved)->toBeTrue()
        ->and($flag->resolvedBy)->toBeInstanceOf(User::class)
        ->and($flag->post)->toBeInstanceOf(Post::class);
});

test('tag syncs with posts and filters by category', function () {
    $tag = Tag::factory()->create();
    $post = Post::factory()->create();
    $tag->posts()->attach($post);

    $artist = Tag::factory()->category(Tag::CATEGORY_ARTIST)->create();

    expect($tag->posts)->toHaveCount(1)
        ->and($post->fresh()->tags)->toHaveCount(1)
        ->and(Tag::query()->byCategory(Tag::CATEGORY_ARTIST)->count())->toBe(1)
        ->and($artist->category)->toBe(Tag::CATEGORY_ARTIST);
});

test('tag search scope finds tags by prefix', function () {
    $tag = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);
    Tag::factory()->create(['name' => 'blue_eyes', 'slug' => 'blue-eyes']);

    // Полнотекстовый поиск реализован на Фазе 4 (TZ_DEVELOPER.md 4.1).
    expect(Tag::query()->search('cat')->pluck('name')->all())->toBe([$tag->name]);
});

test('tag alias points to the target tag', function () {
    $alias = TagAlias::factory()->approved()->create();

    expect($alias->alias)->toBeInstanceOf(Tag::class)
        ->and($alias->is_pending)->toBeFalse()
        ->and($alias->creator)->toBeInstanceOf(User::class);
});

test('tag implication links predicate and consequent', function () {
    $implication = TagImplication::factory()->create();

    expect($implication->predicate)->toBeInstanceOf(Tag::class)
        ->and($implication->consequent)->toBeInstanceOf(Tag::class)
        ->and($implication->is_pending)->toBeTrue();
});
