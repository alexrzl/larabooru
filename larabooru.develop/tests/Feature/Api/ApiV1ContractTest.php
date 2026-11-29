<?php

use App\Models\Post;

/**
 * Контракт API v1 (4.7, ADR-0024) и детерминизм курсорной сортировки (§3.6).
 */
function apiPublicPost(int $score): Post
{
    return Post::factory()->create([
        'score' => $score,
        'status' => Post::STATUS_ACTIVE,
        'visibility' => Post::VISIBILITY_PUBLIC,
        'rating' => Post::RATING_SAFE,
    ]);
}

test('api v1 uses the flat documented format, not json:api documents', function () {
    apiPublicPost(1);

    $payload = $this->getJson('/api/v1/posts')->assertOk()->json();

    // ADR-0024: плоский `data`, без `attributes`/`relationships`/`type` документа.
    expect($payload)->toHaveKey('data')
        ->and($payload['data'][0])->toHaveKey('id')
        ->and($payload['data'][0])->not->toHaveKey('attributes')
        ->and($payload['data'][0])->not->toHaveKey('relationships');
});

test('score sorting is deterministic and paginates without duplicates', function () {
    // Одинаковый score у всех: без tie-breaker по id порядок недетерминирован,
    // и между страницами появлялись дубли/пропуски (§3.6 ревью 2026-11-28).
    $posts = collect(range(1, 5))->map(fn (): Post => apiPublicPost(10));

    $first = $this->getJson('/api/v1/posts?sort=score&per_page=2')->assertOk()->json();
    $second = $this->getJson('/api/v1/posts?sort=score&per_page=2&cursor='.urlencode((string) $first['meta']['next_cursor']))
        ->assertOk()
        ->json();

    $firstIds = collect($first['data'])->pluck('id')->all();
    $secondIds = collect($second['data'])->pluck('id')->all();

    $expected = $posts->pluck('id')->sortDesc()->values()->all();

    expect($firstIds)->toBe(array_slice($expected, 0, 2))
        ->and($secondIds)->toBe(array_slice($expected, 2, 2))
        ->and(array_intersect($firstIds, $secondIds))->toBe([]);
});
