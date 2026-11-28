<?php

use App\Models\Post;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * С11 пост-ревью 2026-11-23: у веб-поиска не было потолка числа тегов и длины
 * запроса, а у поисковых запросов — предела выполнения. Проверяем паритет
 * с API-поиском и применение `statement_timeout` (B24: лимит снимается после
 * запроса и не остаётся на соединении).
 */

/** Строка из N тегов через пробел. */
function tagsLine(int $count): string
{
    return implode(' ', array_map(static fn (int $i): string => 'tag'.$i, range(1, $count)));
}

test('web search rejects more tags than the limit', function () {
    Post::factory()->create();

    $this->getJson('/posts?tags='.urlencode(tagsLine(21)))
        ->assertStatus(422)
        ->assertJsonValidationErrors('tags');
});

test('web search accepts the limit number of tags', function () {
    Post::factory()->create();

    $this->getJson('/posts?tags='.urlencode(tagsLine(20)))
        ->assertOk();
});

test('web search rejects a query longer than the limit', function () {
    Post::factory()->create();

    $this->getJson('/posts?tags='.urlencode(str_repeat('a', 201)))
        ->assertStatus(422)
        ->assertJsonValidationErrors('tags');
});

test('api list search rejects more tags than the limit', function () {
    Post::factory()->create();

    $this->getJson('/api/v1/posts?tags='.urlencode(tagsLine(21)))
        ->assertStatus(422)
        ->assertJsonValidationErrors('tags');
});

test('api fulltext search rejects more tags than the limit', function () {
    Post::factory()->create();

    $this->postJson('/api/v1/posts/search', ['tags' => array_map(
        static fn (int $i): string => 'tag'.$i,
        range(1, 21),
    )])
        ->assertStatus(422)
        ->assertJsonValidationErrors('tags');
});

test('web search applies a statement timeout and removes it afterwards', function () {
    Post::factory()->create();

    $before = (string) DB::selectOne('SHOW statement_timeout')->statement_timeout;
    $during = null;

    // Значение снимаем в момент выполнения тегового запроса: после ответа
    // лимит уже снят (B24), поэтому проверять «после» бессмысленно.
    DB::listen(function (QueryExecuted $query) use (&$during): void {
        if ($during === null && str_contains($query->sql, 'tags_array')) {
            $during = (string) DB::selectOne('SHOW statement_timeout')->statement_timeout;
        }
    });

    $this->getJson('/posts?tags=tag1')->assertOk();

    expect($during)->toBe('5s')
        ->and((string) DB::selectOne('SHOW statement_timeout')->statement_timeout)->toBe($before);
});
