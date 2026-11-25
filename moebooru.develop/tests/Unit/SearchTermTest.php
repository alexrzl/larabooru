<?php

use App\Support\Search\SearchTerm;

/**
 * Н1 пост-ревью 2026-11-23: единая очистка поискового термина для LIKE/ILIKE.
 */
test('search term strips like wildcards and trims', function () {
    expect(SearchTerm::clean('  al%ce_  '))->toBe('alce')
        ->and(SearchTerm::clean('artist'))->toBe('artist')
        ->and(SearchTerm::clean(''))->toBe('');
});

test('non-scalar search terms degrade to an empty term instead of warning', function () {
    expect(SearchTerm::clean(null))->toBe('')
        ->and(SearchTerm::clean(['dark']))->toBe('');
});
