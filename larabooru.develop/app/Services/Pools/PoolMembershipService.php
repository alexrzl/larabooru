<?php

declare(strict_types=1);

namespace App\Services\Pools;

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Services\Counters\CountersService;
use App\Services\Posts\PostHierarchyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Состав пула (волна 21–23): добавление поста с правилом «родитель — первым»
 * и удаление с опциями «только пост», «с дочерними», «новый родитель».
 */
final class PoolMembershipService
{
    public function __construct(private readonly PostHierarchyService $hierarchy) {}

    public function add(Pool $pool, Post $post, CountersService $counters): bool
    {
        return DB::transaction(function () use ($pool, $post, $counters): bool {
            /** @var Pool $locked */
            $locked = Pool::query()->lockForUpdate()->findOrFail($pool->getKey());

            if ($locked->posts()->whereKey($post->getKey())->exists()) {
                return false;
            }

            if ($post->children()->exists()) {
                // Родитель всегда первым: сдвигаем существующие и ставим 1.
                DB::table('pool_post')
                    ->where('pool_id', $locked->getKey())
                    ->increment('sequence');

                $sequence = 1;
            } else {
                $sequence = ((int) $locked->posts()->max('pool_post.sequence')) + 1;
            }

            $locked->posts()->syncWithoutDetaching([
                $post->getKey() => ['sequence' => $sequence],
            ]);

            // Пересчёт, а не инкремент: как `PoolObserver` и API-контроллер.
            $counters->recomputePools([(int) $locked->getKey()]);

            return true;
        });
    }

    /**
     * Убрать пост из пула (волна 23).
     *
     * `$newParentUlid` — глобально переназначить детей на выбранного ребёнка
     * (он должен быть в этом же пуле) и убрать старого родителя из пула.
     * `$withChildren` — убрать из пула и дочерние посты (только в этом пуле).
     */
    public function remove(
        Pool $pool,
        Post $post,
        User $actor,
        bool $withChildren,
        ?string $newParentUlid,
        CountersService $counters,
    ): void {
        DB::transaction(function () use ($pool, $post, $actor, $withChildren, $newParentUlid, $counters): void {
            if (! $pool->posts()->whereKey($post->getKey())->exists()) {
                return;
            }

            if ($newParentUlid !== null) {
                // Защита в глубину: request уже требует стафф, но сервис
                // вызывается и вне HTTP-слоя.
                if (! $actor->hasAnyRole(['moderator', 'admin'])) {
                    throw new AuthorizationException(__('common.forbidden'));
                }

                $newParent = Post::query()
                    ->where('ulid', Str::upper($newParentUlid))
                    ->where('parent_id', $post->getKey())
                    ->first();

                if (! $newParent instanceof Post
                    || $newParent->trashed()
                    || ! $pool->posts()->whereKey($newParent->getKey())->exists()) {
                    throw ValidationException::withMessages([
                        'new_parent_ulid' => __('posts.delete_parent_not_child'),
                    ]);
                }

                // Переназначение глобальное: проверяем права на всех детей,
                // включая мягко удалённых (их тоже переносит reparentChildren).
                foreach (Post::query()->withTrashed()->where('parent_id', $post->getKey())->get() as $child) {
                    Gate::forUser($actor)->authorize('update', $child);
                }

                try {
                    $this->hierarchy->reparentChildren(
                        (int) $post->getKey(),
                        (int) $newParent->getKey(),
                    );
                } catch (InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        'new_parent_ulid' => __('posts.delete_parent_not_child'),
                    ]);
                }

                // Порядок блокировок: сначала посты (в reparentChildren), затем
                // строка пула — как у удаления поста, без AB-BA.
                /** @var Pool $locked */
                $locked = Pool::query()->lockForUpdate()->findOrFail($pool->getKey());
                $locked->posts()->detach($post->getKey());
                $counters->recomputePools([(int) $locked->getKey()]);

                return;
            }

            /** @var Pool $locked */
            $locked = Pool::query()->lockForUpdate()->findOrFail($pool->getKey());

            $ids = [(int) $post->getKey()];

            if ($withChildren) {
                $poolIds = $locked->posts()
                    ->pluck('posts.id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                $childIds = Post::query()
                    ->where('parent_id', $post->getKey())
                    ->whereIn('id', $poolIds)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

                $ids = array_values(array_unique([...$ids, ...$childIds]));
            }

            $locked->posts()->detach($ids);
            $counters->recomputePools([(int) $locked->getKey()]);
        });
    }
}
