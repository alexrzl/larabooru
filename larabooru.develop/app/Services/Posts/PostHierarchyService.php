<?php

declare(strict_types=1);

namespace App\Services\Posts;

use App\Models\Post;
use App\Repositories\PostRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Связи «родитель/дочерние» у постов (TZ_DEVELOPER.md 4.2, волна 10).
 *
 * - `resolve()` — принимает id или ULID и возвращает пост;
 * - `wouldCycle()` — не даёт сделать пост потомком самого себя;
 * - `refresh()` — пересчитывает денормализованный `posts.has_children` у родителя
 *   (флаг никем не поддерживался: проставлялся только вручную/в сидерах);
 * - `detachChildren()` — при удалении родителя снимает `parent_id` у детей
 *   (волна 11, решение владельца);
 * - `lockForDeletion()` — блокирует удаляемый пост вместе с родителем и детьми
 *   одним запросом в порядке id.
 */
final class PostHierarchyService
{
    /** Страховка от битой цепочки родителей при обходе. */
    private const MAX_DEPTH = 100;

    public function __construct(private readonly PostRepository $repository) {}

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

    /**
     * Заблокировать строки постов в порядке id (`SELECT … FOR UPDATE ORDER BY id`).
     *
     * Общий приём для путей, которые меняют родство: удаление родителя и правка
     * `parent_id`. PostgreSQL кладёт `LockRows` выше `Sort`, поэтому блокировки
     * берутся в порядке id — встречные операции не дают AB-BA.
     *
     * @return array<int, Post> заблокированные строки; ключ — id поста
     */
    public function lockPostsInIdOrder(int ...$ids): array
    {
        $ids = array_values(array_unique(array_filter(
            $ids,
            static fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return [];
        }

        sort($ids);

        // `withTrashed()`: блокируем и мягко удалённый пост — вызывающий сам
        // решает по `deleted_at`, годится ли строка.
        return Post::query()
            ->withTrashed()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy(static fn (Post $post): int => (int) $post->getKey())
            ->all();
    }

    /**
     * Заблокировать удаляемый пост, его родителя и детей одним запросом в порядке id.
     *
     * Удаление трогает три группы строк: сам пост, его детей (`detachChildren()`)
     * и родителя (`refresh()`). Если детей лочить позже отдельным `UPDATE`,
     * встречное удаление родителя P и ребёнка C даёт AB-BA: `destroy(P)` держит
     * P и хочет C, `destroy(C)` держит C и хочет P (это и находило Pro-ревью
     * 2026-12-04). Поэтому все три группы блокируются здесь же, одним запросом.
     *
     * @return Post|null пост под блокировкой; `null`, если он уже мягко удалён
     *                   или исчез (маршрут пришёл с устаревшей моделью)
     */
    public function lockForDeletion(int $postId, ?int $parentId = null): ?Post
    {
        // Дети читаются без блокировки: их id нужны лишь для того, чтобы взять
        // блокировку сразу на всю тройку в одном порядке. Рассинхрон безвреден:
        // `detachChildren()` перечитывает детей под блокировкой родителя, а
        // «проскочивший» ребёнок появляется только после коммита переноса —
        // тот пишет `parent_id` уже после взятия своих блокировок.
        $childIds = Post::query()
            ->withTrashed()
            ->where('parent_id', $postId)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $rows = $this->lockPostsInIdOrder($postId, $parentId ?? 0, ...$childIds);

        $post = $rows[$postId] ?? null;

        return $post instanceof Post && $post->deleted_at === null ? $post : null;
    }

    /**
     * Назначить нового родителя детям удаляемого поста (волна 20).
     *
     * Все дети (включая мягко удалённых, как и `detachChildren()`) переводятся
     * на `$newParentId`, а сам новый родитель становится корнем. Блокировки —
     * в порядке id через `lockPostsInIdOrder()`, иначе встречное удаление
     * родителя и ребёнка снова даёт AB-BA.
     *
     * @return int число переназначенных детей (без нового родителя)
     */
    public function reparentChildren(int $parentId, int $newParentId): int
    {
        if ($parentId === $newParentId) {
            throw new InvalidArgumentException('Пост не может быть родителем самому себе.');
        }

        return DB::transaction(function () use ($parentId, $newParentId): int {
            // Первичный список детей — только чтобы взять блокировки в порядке id.
            /** @var list<int> $initialChildIds */
            $initialChildIds = Post::query()
                ->withTrashed()
                ->where('parent_id', $parentId)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            /** @var array<int, Post> $rows */
            $rows = $this->lockPostsInIdOrder($parentId, $newParentId, ...$initialChildIds);

            // Пока шли к блокировке, детей могли добавить: добираем/лочим их и
            // перечитываем фактический состав уже под блокировкой.
            /** @var list<int> $childIds */
            $childIds = Post::query()
                ->withTrashed()
                ->where('parent_id', $parentId)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $missing = array_values(array_diff($childIds, $initialChildIds));

            if ($missing !== []) {
                $rows = array_replace($rows, $this->lockPostsInIdOrder(...$missing));
            }

            $newParent = $rows[$newParentId] ?? null;

            if (! $newParent instanceof Post || $newParent->trashed()) {
                throw new InvalidArgumentException('Новый родитель удалён или не найден.');
            }

            if (! in_array($newParentId, $childIds, true)) {
                throw new InvalidArgumentException('Новый родитель должен быть ребёнком удаляемого поста.');
            }

            // Новый родитель становится корнем, остальные дети переходят на него.
            Post::query()
                ->withTrashed()
                ->whereKey($newParentId)
                ->update(['parent_id' => null]);

            $reparented = Post::query()
                ->withTrashed()
                ->where('parent_id', $parentId)
                ->whereKeyNot($newParentId)
                ->update(['parent_id' => $newParentId]);

            $newParentHasChildren = Post::query()->where('parent_id', $newParentId)->exists();

            Post::query()->whereKey($parentId)->update(['has_children' => false]);
            Post::query()
                ->whereKey($newParentId)
                ->update(['has_children' => $newParentHasChildren]);

            // Запись query-builder'ом без событий модели — кэш постов чистим руками.
            foreach ([$parentId, $newParentId, ...$childIds] as $postId) {
                $this->repository->invalidateCache($postId);
            }

            return $reparented;
        });
    }

    /**
     * Отсоединить детей удаляемого родителя (волна 11, решение владельца (б)).
     *
     * `parent_id` — обычная ссылка, а не FK с `ON DELETE SET NULL` (схема —
     * `TZ_DEVELOPER.md` §4, не меняется), поэтому после мягкого удаления
     * родителя дети продолжали бы указывать на невидимый пост: полоса родства
     * теряет родителя (`kinship.parent = null`), а `siblings_count` продолжает
     * считать братьев и сестёр. Дети становятся самостоятельными корнями.
     *
     * Отсоединяются и мягко удалённые дети: восстановления поста сейчас нет, но
     * возвращать пост со ссылкой на невидимого родителя не нужно.
     *
     * @return int число отсоединённых детей
     */
    public function detachChildren(int $parentId): int
    {
        return DB::transaction(function () use ($parentId): int {
            $parent = Post::query()->lockForUpdate()->find($parentId);

            if (! $parent instanceof Post) {
                return 0;
            }

            /** @var list<int> $childIds */
            $childIds = Post::query()
                ->withTrashed()
                ->where('parent_id', $parentId)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($childIds === []) {
                return 0;
            }

            $detached = Post::query()
                ->withTrashed()
                ->whereIn('id', $childIds)
                ->update(['parent_id' => null]);

            // Флаг считается по неудалённым детям — после отсоединения их нет.
            Post::query()->whereKey($parentId)->update(['has_children' => false]);

            // Запись идёт query-builder'ом (без событий модели), поэтому кэш
            // постов чистим руками: у детей изменился `parent_id`, у родителя —
            // `has_children`. Иначе `post:{id}` (TTL 1 ч) отдавал бы старое.
            foreach ($childIds as $childId) {
                $this->repository->invalidateCache($childId);
            }

            $this->repository->invalidateCache($parentId);

            return $detached;
        });
    }
}
