<?php

namespace App\Observers;

use App\Models\Favorite;
use App\Services\Counters\CountersService;

/**
 * Счётчик избранного: `posts.favorites_count` (TZ_DEVELOPER.md 4.3).
 */
final class FavoriteObserver
{
    public function __construct(private readonly CountersService $counters) {}

    public function created(Favorite $favorite): void
    {
        $this->counters->recomputePosts([$favorite->post_id]);
    }

    public function deleted(Favorite $favorite): void
    {
        $this->counters->recomputePosts([$favorite->post_id]);
    }
}
