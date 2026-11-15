<?php

use App\Models\Comment;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Note;
use App\Models\Pool;
use App\Models\Post;
use App\Models\Tag;
use Illuminate\Support\Facades\DB;

/**
 * ФАЗА 4.1 — триггеры `search_vector` заполняют векторы
 * (TZ_DEVELOPER.md 4.4, docs/dev-phase-04.md).
 */
function searchVectorOf(string $table, int $id): string
{
    $row = DB::selectOne("select search_vector::text as vector from {$table} where id = ?", [$id]);

    return (string) ($row->vector ?? '');
}

test('post search vector uses tags (weight A) and source (weight B)', function () {
    $post = Post::factory()->create([
        'tags_string' => '1girl cat_ears',
        'source' => 'https://example.com/artwork',
    ]);

    $vector = searchVectorOf('posts', $post->id);

    expect($vector)->toContain("'1girl':1A")
        ->and($vector)->toContain('A')
        ->and($vector)->toContain('B')
        ->and($vector)->toContain('example.com');

    $post->update(['tags_string' => '1girl solo']);

    $vector = searchVectorOf('posts', $post->id);

    expect($vector)->toContain("'solo'")
        ->and($vector)->not->toContain("'cat'");
});

test('post search vector matches tsquery with prefix search', function () {
    Post::factory()->create(['tags_string' => 'cat_ears blue_eyes', 'source' => null]);
    Post::factory()->create(['tags_string' => '1girl', 'source' => null]);

    $found = Post::query()
        ->whereRaw("search_vector @@ to_tsquery('simple', 'cat:*')")
        ->count();

    expect($found)->toBe(1);
});

test('tag, pool and comment search vectors are filled by triggers', function () {
    $tag = Tag::factory()->create(['name' => 'cat_ears', 'slug' => 'cat-ears']);
    $pool = Pool::factory()->create(['name' => 'Мои любимые', 'description' => 'Подборка работ']);
    $comment = Comment::factory()->create(['body' => 'Отличная работа, очень нравится']);

    // `simple`-парсер разбивает `cat_ears` на токены `cat` и `ears`
    // (частичные запросы с `_` покрывает pg_trgm в `Tag::scopeSearch`).
    expect(searchVectorOf('tags', $tag->id))->toContain("'cat'")
        ->and(searchVectorOf('tags', $tag->id))->toContain("'ears'")
        ->and(searchVectorOf('pools', $pool->id))->not->toBe('')
        ->and(searchVectorOf('comments', $comment->id))->not->toBe('');
});

test('russian dictionary stems russian words in comments, notes and forum', function () {
    $comment = Comment::factory()->create(['body' => 'Красивые кошки на картинке']);
    $note = Note::factory()->create(['body' => 'Перевести текст на русский язык']);
    $topic = ForumTopic::factory()->create(['title' => 'Обсуждение аниме']);
    $forumPost = ForumPost::factory()->create(['body' => 'Мне нравится этот сериал']);

    // Стемминг: «кошки» → «кошк», поэтому запрос «кошка» находит комментарий.
    $matched = Comment::query()
        ->whereRaw("search_vector @@ plainto_tsquery('russian', ?)", ['кошка'])
        ->whereKey($comment->id)
        ->exists();

    expect($matched)->toBeTrue()
        ->and(searchVectorOf('notes', $note->id))->not->toBe('')
        ->and(searchVectorOf('forum_topics', $topic->id))->not->toBe('')
        ->and(searchVectorOf('forum_posts', $forumPost->id))->not->toBe('');
});
