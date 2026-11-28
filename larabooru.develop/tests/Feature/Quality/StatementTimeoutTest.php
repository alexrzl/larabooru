<?php

use App\Models\Post;
use App\Services\Search\PostSearchService;
use App\Support\Postgres\StatementTimeout;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * B24 / §1.6 плана 2026-11-28: `statement_timeout` живёт только на время
 * поискового запроса. После него соединение возвращается к прежнему значению,
 * и лимит не уезжает в следующие запросы (Horizon, повторные запросы в одном
 * процессе), а `relatedPosts()` на странице поста больше его не ставит.
 */

/** Текущее значение `statement_timeout` соединения (как его показывает PostgreSQL). */
function currentStatementTimeout(): string
{
    return (string) DB::selectOne('SHOW statement_timeout')->statement_timeout;
}

test('statement timeout is active inside the callback and restored after it', function () {
    config(['database.connections.pgsql.statement_timeout' => 5000]);

    $before = currentStatementTimeout();

    $during = StatementTimeout::run(fn (): string => currentStatementTimeout());

    expect($during)->toBe('5s')
        ->and(currentStatementTimeout())->toBe($before);
});

test('statement timeout does not leak into the next query', function () {
    config(['database.connections.pgsql.statement_timeout' => 5000]);

    $before = currentStatementTimeout();

    // Два последовательных запроса в одном тесте: первый — под лимитом,
    // второй — уже после его снятия.
    StatementTimeout::run(fn () => DB::selectOne('select 1 as value'));
    $afterFirst = currentStatementTimeout();

    DB::selectOne('select 1 as value');
    $afterSecond = currentStatementTimeout();

    expect($afterFirst)->toBe($before)
        ->and($afterSecond)->toBe($before);
});

test('search service does not set a statement timeout while building a query', function () {
    $search = app(PostSearchService::class);
    $before = currentStatementTimeout();

    // `baseQuery()` вызывается и из `relatedPosts()` обычной страницы поста,
    // поэтому ни он, ни `searchByTags()` лимит ставить не должны.
    $search->baseQuery();
    $search->searchByTags(['1girl']);

    expect(currentStatementTimeout())->toBe($before);
});

test('api list search removes the statement timeout after the request', function () {
    config(['database.connections.pgsql.statement_timeout' => 5000]);

    Post::factory()->withTags(['1girl'])->create();

    $before = currentStatementTimeout();
    $during = null;

    DB::listen(function (QueryExecuted $query) use (&$during): void {
        if ($during === null && str_contains($query->sql, 'tags_array')) {
            $during = currentStatementTimeout();
        }
    });

    $this->getJson('/api/v1/posts?tags=1girl')->assertOk();

    expect($during)->toBe('5s')
        ->and(currentStatementTimeout())->toBe($before);
});
