<?php

use Illuminate\Support\Facades\DB;

/**
 * Dev-ФАЗА 10 — индексы и планы запросов.
 *
 * Проверяем не имена, а **определения** индексов (`pg_indexes.indexdef`):
 * так тест не ломается от переименований и точно отражает, что индекс покрывает
 * нужные колонки и тип (GIN/BRIN/B-tree).
 */
function indexDefinitions(): string
{
    $rows = DB::select('select indexdef from pg_indexes');

    return implode("\n", array_map(static fn ($row): string => (string) $row->indexdef, $rows));
}

test('search and tag indexes are in place', function () {
    $definitions = indexDefinitions();

    expect($definitions)->toContain('USING gin (tags_array)')          // posts.tags_array
        ->and($definitions)->toContain('USING gin (search_vector)')     // posts/tags/comments
        ->and($definitions)->toContain('USING brin (created_at)')       // analytics_events
        ->and($definitions)->toContain('gin (tags)');                   // user_blacklisted_tags
});

test('hot read paths have supporting indexes', function () {
    $definitions = indexDefinitions();

    // posts(status, created_at DESC) — список постов.
    expect($definitions)->toMatch('/posts.*\(status, created_at DESC\)/s')
        // posts(user_id) — «мои посты».
        ->and($definitions)->toContain('posts_user_id_index')
        // comments(post_id, created_at) — комментарии поста.
        ->and($definitions)->toContain('comments_post_id_created_at_index')
        // dmails(to_id, has_seen) — счётчик непрочитанных.
        ->and($definitions)->toContain('dmails_to_id_has_seen_index')
        // уникальность: md5 поста, имя/слаг тега, голос и избранное.
        ->and($definitions)->toContain('posts_md5_unique')
        ->and($definitions)->toContain('tags_name_unique')
        ->and($definitions)->toContain('tags_slug_unique')
        ->and($definitions)->toContain('post_votes_user_id_post_id_unique')
        ->and($definitions)->toContain('favorites_user_id_post_id_unique');
});

test('the posts list uses its index when sequential scan is disabled', function () {
    DB::statement('SET enable_seqscan = off');

    $plan = collect(DB::select(
        "EXPLAIN SELECT id FROM posts WHERE status = 'active' ORDER BY created_at DESC LIMIT 40"
    ))->map(static fn ($row): string => (string) array_values((array) $row)[0])->implode("\n");

    DB::statement('SET enable_seqscan = on');

    expect($plan)->toContain('posts_status_created_at_index');
});

test('tag filtering uses the gin index on tags_array', function () {
    DB::statement('SET enable_seqscan = off');

    $plan = collect(DB::select(
        "EXPLAIN SELECT id FROM posts WHERE tags_array && ARRAY['1girl']::text[] LIMIT 40"
    ))->map(static fn ($row): string => (string) array_values((array) $row)[0])->implode("\n");

    DB::statement('SET enable_seqscan = on');

    expect($plan)->toContain('posts_tags_array_gin');
});

test('full text search uses the search vector index', function () {
    DB::statement('SET enable_seqscan = off');

    $plan = collect(DB::select(
        "EXPLAIN SELECT id FROM posts WHERE search_vector @@ to_tsquery('simple', 'test:*') LIMIT 40"
    ))->map(static fn ($row): string => (string) array_values((array) $row)[0])->implode("\n");

    DB::statement('SET enable_seqscan = on');

    expect($plan)->toContain('posts_search_vector_gin');
});

/**
 * B6 (волна 4): индексы под сортировки и фильтр ленты.
 */
test('sorting indexes are in place', function () {
    $definitions = indexDefinitions();

    expect($definitions)->toContain('posts_score_id_index')
        ->and($definitions)->toContain('(score DESC, id DESC)')
        ->and($definitions)->toContain('posts_favorites_count_id_index')
        ->and($definitions)->toContain('(favorites_count DESC, id DESC)')
        ->and($definitions)->toContain('posts_visibility_status_created_at_id_index')
        ->and($definitions)->toContain('(visibility, status, created_at DESC, id DESC)');
});

test('score sorting uses its index instead of a full sort', function () {
    DB::statement('SET enable_seqscan = off');

    $plan = collect(DB::select(
        'EXPLAIN SELECT id FROM posts ORDER BY score DESC, id DESC LIMIT 40'
    ))->map(static fn ($row): string => (string) array_values((array) $row)[0])->implode("\n");

    DB::statement('SET enable_seqscan = on');

    expect($plan)->toContain('posts_score_id_index');
});

test('the listed feed plan uses the visibility/status/created_at index', function () {
    DB::statement('SET enable_seqscan = off');

    $plan = collect(DB::select(
        "EXPLAIN SELECT id FROM posts WHERE visibility = 'public' AND status = 'active' ORDER BY created_at DESC, id DESC LIMIT 40"
    ))->map(static fn ($row): string => (string) array_values((array) $row)[0])->implode("\n");

    DB::statement('SET enable_seqscan = on');

    expect($plan)->toContain('posts_visibility_status_created_at_id_index')
        // Сортировка не нужна: индекс уже упорядочен.
        ->and($plan)->not->toContain('Sort');
});
