<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Models\Post;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Связи «родитель/дочерние» у постов (TZ_DEVELOPER.md 4.2, волна 10).
 *
 * - `resolve()` — принимает id или ULID и возвращает пост;
 * - `wouldCycle()` — не даёт сделать пост потомком самого себя;
 * - `refresh()` — пересчитывает денормализованный `posts.has_children` у родителя
 *   (флаг никем не поддерживался: проставлялся только вручную/в сидерах).
 */
final class PostHierarchyService
{
    /** Страховка от битой цепочки родителей при обходе. */
    private const MAX_DEPTH = 100;

    /** Пост по id или ULID (регистр ULID — верхний, как в БД). */
    public function resolve(?string $value): ?Post
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return Post::query()->find((int) $value);
        }

        // ULID регистронезависим по спецификации: в БД хранится верхний регистр.
        return Post::query()->where('ulid', Str::upper($value))->first();
    }

    /**
     * Будет ли цикл, если `$post` сделать ребёнком `$candidateParentId`.
     *
     * Идём вверх по цепочке родителей кандидата: если встретили сам пост —
     * значит кандидат его потомок, и связь замкнёт граф.
     */
    public function wouldCycle(Post $post, ?int $candidateParentId): bool
    {
        $seen = [];
        $current = $candidateParentId;
        $depth = 0;

        while ($current !== null && $depth < self::MAX_DEPTH) {
            if ($current === (int) $post->getKey()) {
                return true;
            }

            if (isset($seen[$current])) {
                // Уже битая цепочка — не даём её продолжить.
                return true;
            }

            $seen[$current] = true;
            $current = Post::query()->whereKey($current)->value('parent_id');
            $current = $current === null ? null : (int) $current;
            $depth++;
        }

        // Цепочка длиннее лимита — считаем связь опасной, а не «дошли до верха»:
        // молчаливый false здесь пропустил бы цикл в глубине.
        return $depth >= self::MAX_DEPTH;
    }

    /**
     * Пересчитать `has_children` у поста (только по неудалённым детям).
     *
     * Строка родителя блокируется на время пересчёта, а запись идёт
     * query-builder'ом: событие модели здесь не нужно (оно тянет
     * `recomputeTags` и сброс кэшей на флаг, не влияющий на теги).
     */
    public function refresh(?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        DB::transaction(function () use ($parentId): void {
            $parent = Post::query()->lockForUpdate()->find($parentId);

            if (! $parent instanceof Post) {
                return;
            }

            $hasChildren = $parent->children()->exists();

            if ((bool) $parent->has_children !== $hasChildren) {
                Post::query()->whereKey($parentId)->update(['has_children' => $hasChildren]);
            }
        });
    }
}
