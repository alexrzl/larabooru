<?php

declare(strict_types=1);

namespace App\Services\Pools;

use App\Models\Pool;
use App\Models\Post;
use App\Services\Counters\CountersService;
use Illuminate\Support\Facades\DB;

/**
 * Состав пула (волна 21): добавление поста с правилом «родитель — первым».
 *
 * Если добавляется пост-родитель (`children()->exists()`), он встаёт на
 * позицию 1, а существующие посты сдвигаются. Остальные — в конец, как раньше.
 * Строка пула блокируется, чтобы параллельные добавления не разъехались по
 * `sequence`.
 */
final class PoolMembershipService
{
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
}
