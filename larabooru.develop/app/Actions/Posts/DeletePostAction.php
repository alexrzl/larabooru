<?php

declare(strict_types=1);

namespace App\Actions\Posts;

use App\Models\Pool;
use App\Models\Post;
use App\Models\User;
use App\Services\Counters\CountersService;
use App\Services\Posts\PostHierarchyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Удаление поста с решением судьбы семьи и пулов (волна 20).
 *
 * В одной транзакции: блокировки `lockForDeletion()`, reparent или detach детей,
 * действия по пулам (оставить / очистить состав / удалить пул), soft delete,
 * `refresh()` флагов. Без тела запроса поведение прежнее — `keep` + пулы
 * остаются.
 */
final class DeletePostAction
{
    public function __construct(
        private readonly PostHierarchyService $hierarchy,
        private readonly CountersService $counters,
    ) {}

    /**
     * @param  list<array{ulid: string, action: string}>  $poolActions
     */
    public function execute(
        User $actor,
        Post $post,
        string $familyAction,
        ?string $newParentUlid,
        array $poolActions,
    ): void {
        if (! in_array($familyAction, ['keep', 'reparent'], true)) {
            throw ValidationException::withMessages([
                'family_action' => __('posts.delete_invalid_family_action'),
            ]);
        }

        DB::transaction(function () use ($actor, $post, $familyAction, $newParentUlid, $poolActions): void {
            $target = $this->hierarchy->lockForDeletion(
                (int) $post->getKey(),
                $post->parent_id === null ? null : (int) $post->parent_id,
            );

            // Пост уже удалили, пока запрос шёл до нас: работа сделана.
            if (! $target instanceof Post) {
                return;
            }

            $oldParentId = $target->parent_id === null ? null : (int) $target->parent_id;

            // Все пулы поста: после удаления их `post_count` надо пересчитать,
            // даже если действие — `keep` (строка `pool_post` остаётся, а
            // денормализованный счётчик иначе считает удалённый пост).
            /** @var list<int> $affectedPoolIds */
            $affectedPoolIds = $target->pools()
                ->pluck('pools.id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($familyAction === 'reparent') {
                $newParent = Post::query()
                    ->where('ulid', Str::upper((string) $newParentUlid))
                    ->where('parent_id', $target->getKey())
                    ->first();

                if (! $newParent instanceof Post) {
                    throw ValidationException::withMessages([
                        'new_parent_ulid' => __('posts.delete_parent_not_child'),
                    ]);
                }

                $this->hierarchy->reparentChildren(
                    (int) $target->getKey(),
                    (int) $newParent->getKey(),
                );
            } else {
                $this->hierarchy->detachChildren((int) $target->getKey());
            }

            /** @var list<int> $clearedPoolIds */
            $clearedPoolIds = [];

            foreach ($poolActions as $row) {
                $pool = Pool::query()
                    ->lockForUpdate()
                    ->where('ulid', $row['ulid'])
                    ->first();

                if (! $pool instanceof Pool || ! $target->pools()->whereKey($pool->getKey())->exists()) {
                    throw ValidationException::withMessages([
                        'pool_actions' => __('pools.not_in_pool'),
                    ]);
                }

                if ($row['action'] === 'clear') {
                    Gate::forUser($actor)->authorize('update', $pool);

                    $pool->posts()->detach();
                    $clearedPoolIds[] = (int) $pool->getKey();
                } elseif ($row['action'] === 'delete') {
                    Gate::forUser($actor)->authorize('delete', $pool);

                    $pool->delete();
                }
            }

            $target->delete();

            // Мягкое удаление поста снимает `has_children` у родителя.
            $this->hierarchy->refresh($oldParentId);

            $recomputePoolIds = array_values(array_unique([
                ...$affectedPoolIds,
                ...$clearedPoolIds,
            ]));

            if ($recomputePoolIds !== []) {
                $this->counters->recomputePools($recomputePoolIds);
            }
        }, 3);
    }
}
