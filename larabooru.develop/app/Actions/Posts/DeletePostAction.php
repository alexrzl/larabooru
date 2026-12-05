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
 * РЈРґР°Р»РµРЅРёРµ РїРѕСЃС‚Р° СЃ СЂРµС€РµРЅРёРµРј СЃСѓРґСЊР±С‹ СЃРµРјСЊРё Рё РїСѓР»РѕРІ (РІРѕР»РЅР° 20).
 *
 * Р’ РѕРґРЅРѕР№ С‚СЂР°РЅР·Р°РєС†РёРё: Р±Р»РѕРєРёСЂРѕРІРєРё `lockForDeletion()`, reparent РёР»Рё detach РґРµС‚РµР№,
 * РґРµР№СЃС‚РІРёСЏ РїРѕ РїСѓР»Р°Рј (РѕСЃС‚Р°РІРёС‚СЊ / РѕС‡РёСЃС‚РёС‚СЊ СЃРѕСЃС‚Р°РІ / СѓРґР°Р»РёС‚СЊ РїСѓР»), soft delete,
 * `refresh()` С„Р»Р°РіРѕРІ. Р‘РµР· С‚РµР»Р° Р·Р°РїСЂРѕСЃР° РїРѕРІРµРґРµРЅРёРµ РїСЂРµР¶РЅРµРµ вЂ” `keep` + РїСѓР»С‹
 * РѕСЃС‚Р°СЋС‚СЃСЏ.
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

            // РџРѕСЃС‚ СѓР¶Рµ СѓРґР°Р»РёР»Рё, РїРѕРєР° Р·Р°РїСЂРѕСЃ С€С‘Р» РґРѕ РЅР°СЃ: СЂР°Р±РѕС‚Р° СЃРґРµР»Р°РЅР°.
            if (! $target instanceof Post) {
                return;
            }

            $oldParentId = $target->parent_id === null ? null : (int) $target->parent_id;

            // Р’СЃРµ РїСѓР»С‹ РїРѕСЃС‚Р°: РїРѕСЃР»Рµ СѓРґР°Р»РµРЅРёСЏ РёС… `post_count` РЅР°РґРѕ РїРµСЂРµСЃС‡РёС‚Р°С‚СЊ,
            // РґР°Р¶Рµ РµСЃР»Рё РґРµР№СЃС‚РІРёРµ вЂ” `keep` (СЃС‚СЂРѕРєР° `pool_post` РѕСЃС‚Р°С‘С‚СЃСЏ, Р°
            // РґРµРЅРѕСЂРјР°Р»РёР·РѕРІР°РЅРЅС‹Р№ СЃС‡С‘С‚С‡РёРє РёРЅР°С‡Рµ СЃС‡РёС‚Р°РµС‚ СѓРґР°Р»С‘РЅРЅС‹Р№ РїРѕСЃС‚).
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

            // РњСЏРіРєРѕРµ СѓРґР°Р»РµРЅРёРµ РїРѕСЃС‚Р° СЃРЅРёРјР°РµС‚ `has_children` Сѓ СЂРѕРґРёС‚РµР»СЏ.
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
