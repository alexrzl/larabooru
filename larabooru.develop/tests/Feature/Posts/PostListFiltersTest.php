<?php

use App\Models\User;
use App\Services\Posts\PostListFilters;
use Illuminate\Http\Request;

/**
 * G6 ревью 2026-12-12: правила фильтров ленты вынесены в `PostListFilters`.
 * Проверяем приоритет URL над cookie, сброс рейтинга и «гостю cookie не читаем».
 */
function filtersRequest(string $uri = '/posts', array $cookies = [], ?User $user = null): Request
{
    $request = Request::create($uri, 'GET', [], $cookies);

    if ($user !== null) {
        $request->setUserResolver(fn () => $user);
    }

    return $request;
}

test('empty request falls back to defaults', function () {
    $filters = (new PostListFilters)->fromRequest(filtersRequest());

    expect($filters)->toBe([
        'tags' => '',
        'rating' => null,
        'sort' => 'newest',
        'period' => null,
    ]);
});

test('the quick-filter cookie sets the period and score sorting', function () {
    $filters = (new PostListFilters)->fromRequest(filtersRequest('/posts', ['posts_quick' => 'week']));

    expect($filters['period'])->toBe('week')
        ->and($filters['sort'])->toBe('score');
});

test('an explicit sort disables the quick cookie', function () {
    $filters = (new PostListFilters)->fromRequest(
        filtersRequest('/posts?sort=newest', ['posts_quick' => 'month']),
    );

    expect($filters['period'])->toBeNull()
        ->and($filters['sort'])->toBe('newest');
});

test('a rating cookie is applied only to authenticated users', function () {
    $guest = (new PostListFilters)->fromRequest(filtersRequest('/posts', ['posts_rating' => 'explicit']));

    $user = User::factory()->create();
    $member = (new PostListFilters)->fromRequest(
        filtersRequest('/posts', ['posts_rating' => 'explicit'], $user),
    );

    expect($guest['rating'])->toBeNull()
        ->and($member['rating'])->toBe('explicit');
});

test('an explicit empty rating in the url resets the cookie', function () {
    $user = User::factory()->create();

    $filters = (new PostListFilters)->fromRequest(
        filtersRequest('/posts?rating=', ['posts_rating' => 'explicit'], $user),
    );

    expect($filters['rating'])->toBeNull();
});

test('junk values and malformed cookies are ignored', function () {
    $filters = (new PostListFilters)->fromRequest(filtersRequest(
        '/posts?rating=nope&period=year',
        ['posts_quick' => ['week']],
    ));

    expect($filters['rating'])->toBeNull()
        ->and($filters['period'])->toBeNull();
});

test('the tags string is passed through as is', function () {
    $filters = (new PostListFilters)->fromRequest(filtersRequest('/posts?tags=1girl+-solo'));

    expect($filters['tags'])->toBe('1girl -solo');
});
