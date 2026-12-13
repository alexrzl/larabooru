<?php

namespace App\Services\Posts;

use App\Models\Post;
use App\Models\User;
use App\Services\Search\PostSearchService;
use Illuminate\Database\Eloquent\Collection;

/**
 * Связанные посты для страницы поста (G6): первые три тега через тот же поиск,
 * что API и лента.
 */
final class RelatedPostsService
{
    public const LIMIT = 12;

    public function __construct(private readonly PostSearchService $search) {}

    /**
     * @return Collection<int, Post>
     */
    public function posts(Post $post, ?User $user, int $limit = self::LIMIT): Collection
    {
        $tags = array_slice($post->tags_array ?? [], 0, 3);

        if ($tags === []) {
            return new Collection;
        }

        return $this->search
            ->searchByTags($tags)
            ->guestSafe($user)
            ->withCardRelations($user)
            ->whereKeyNot($post->getKey())
            ->limit($limit)
            ->get();
    }
}
