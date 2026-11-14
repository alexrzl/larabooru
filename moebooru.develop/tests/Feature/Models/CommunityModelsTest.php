<?php

use App\Models\Artist;
use App\Models\ArtistUrl;
use App\Models\Comment;
use App\Models\CommentFragment;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\Pool;
use App\Models\Post;
use App\Models\Tag;
use App\Models\User;

/**
 * AI-Фаза 3, батч C: художники, комментарии/форум, пулы, заметки (docs/ai-phase-03.md).
 * Для каждой модели — создание через фабрику и проверка связей.
 */
test('artist is aliased to another artist and has urls', function () {
    $target = Artist::factory()->create();
    $artist = Artist::factory()->create(['alias_id' => $target->id, 'group_id' => $target->id]);
    ArtistUrl::factory()->for($artist)->create();

    expect($artist->alias->is($target))->toBeTrue()
        ->and($artist->group->is($target))->toBeTrue()
        ->and($artist->updater)->toBeInstanceOf(User::class)
        ->and($artist->urls)->toHaveCount(1)
        ->and($artist->ulid)->toHaveLength(26);
});

test('comment belongs to post and user and has fragments', function () {
    $comment = Comment::factory()->create();
    CommentFragment::factory()->for($comment)->create();

    expect($comment->post)->toBeInstanceOf(Post::class)
        ->and($comment->user)->toBeInstanceOf(User::class)
        ->and($comment->fragments)->toHaveCount(1)
        ->and($comment->is_spam)->toBeFalse()
        ->and($comment->post->comments)->toHaveCount(1)
        ->and($comment->user->comments)->toHaveCount(1);
});

test('forum topic keeps flags and collects posts', function () {
    $topic = ForumTopic::factory()->sticky()->create();
    ForumPost::factory()->for($topic, 'topic')->create();

    expect($topic->is_sticky)->toBeTrue()
        ->and($topic->is_locked)->toBeTrue()
        ->and($topic->creator)->toBeInstanceOf(User::class)
        ->and($topic->posts)->toHaveCount(1);
});

test('forum post nests under a parent message', function () {
    $topic = ForumTopic::factory()->create();
    $parent = ForumPost::factory()->for($topic, 'topic')->create();
    $child = ForumPost::factory()->for($topic, 'topic')->create(['parent_id' => $parent->id]);

    expect($child->parent->is($parent))->toBeTrue()
        ->and($parent->children)->toHaveCount(1)
        ->and($child->topic->is($topic))->toBeTrue();
});

test('pool keeps posts ordered by sequence', function () {
    $pool = Pool::factory()->create();
    $first = Post::factory()->create();
    $second = Post::factory()->create();

    $pool->posts()->attach($first->id, ['sequence' => 2]);
    $pool->posts()->attach($second->id, ['sequence' => 1]);

    $ordered = $pool->posts()->pluck('posts.id')->all();

    expect($ordered)->toBe([$second->id, $first->id])
        ->and($pool->is_public)->toBeTrue()
        ->and($pool->user)->toBeInstanceOf(User::class)
        ->and($first->pools)->toHaveCount(1);
});

test('note stores geometry and has versions', function () {
    $note = Note::factory()->create();
    NoteVersion::factory()->for($note)->create();

    expect($note->geometry)->toBe(['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.15])
        ->and($note->type)->toBe(Note::TYPE_RECTANGLE)
        ->and($note->is_active)->toBeTrue()
        ->and($note->versions)->toHaveCount(1)
        ->and($note->post)->toBeInstanceOf(Post::class)
        ->and($note->post->notes)->toHaveCount(1);
});

test('note link variant uses from/to geometry', function () {
    $note = Note::factory()->link()->create();

    expect($note->type)->toBe(Note::TYPE_LINK)
        ->and($note->geometry)->toBe(['from' => [0.1, 0.2], 'to' => [0.4, 0.5]]);
});

test('note version keeps snapshot and belongs to note and user', function () {
    $version = NoteVersion::factory()->create();

    expect($version->note)->toBeInstanceOf(Note::class)
        ->and($version->user)->toBeInstanceOf(User::class)
        ->and($version->geometry)->toBeArray()
        ->and($version->getAttribute('updated_at'))->toBeNull();
});

test('post exposes comments, notes and pools relations', function () {
    $post = Post::factory()->create();
    $tag = Tag::factory()->create();

    Comment::factory()->for($post)->create();
    Note::factory()->for($post)->create();
    $pool = Pool::factory()->create();
    $pool->posts()->attach($post->id, ['sequence' => 1]);
    $post->tags()->attach($tag);

    expect($post->comments)->toHaveCount(1)
        ->and($post->notes)->toHaveCount(1)
        ->and($post->pools)->toHaveCount(1)
        ->and($post->tags)->toHaveCount(1);
});
