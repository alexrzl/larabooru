<?php

namespace App\Services\Tags;

use App\Models\TagAlias;
use App\Models\TagImplication;
use Illuminate\Validation\ValidationException;

/**
 * Резолв имён тегов (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Три операции по ТЗ:
 * - `normalizeName()` — `trim` + нижний регистр + пробелы → `_` (ADR-0010);
 * - `resolve()` — разворачивает алиасы (только одобренные, `is_pending = false`)
 *   с защитой от циклов;
 * - `applyImplications()` — транзитивно добавляет консеквенты импликаций.
 *
 * Сервис ничего не пишет в БД (создание отсутствующих тегов — в
 * `UpdatePostTagsAction`), чтобы его можно было использовать в валидации.
 */
final class TagResolverService
{
    private const MAX_ALIAS_DEPTH = 10;

    public function normalizeName(string $name): string
    {
        $normalized = preg_replace('/\s+/u', '_', mb_strtolower(trim($name))) ?? '';

        return trim($normalized, '_');
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public function resolve(array $names): array
    {
        $resolved = [];

        foreach ($names as $name) {
            $normalized = $this->normalizeName($name);

            if ($normalized === '') {
                continue;
            }

            $resolved[$this->followAliases($normalized)] = true;
        }

        return array_map('strval', array_keys($resolved));
    }

    /**
     * @param  list<int>  $ids
     * @return list<int> исходные теги + транзитивные консеквенты
     */
    public function applyImplications(array $ids): array
    {
        $result = array_fill_keys($ids, true);
        $queue = $ids;

        while ($queue !== []) {
            $consequents = TagImplication::query()
                ->whereIn('predicate_id', $queue)
                ->where('is_pending', false)
                ->pluck('consequent_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $queue = [];

            foreach ($consequents as $consequentId) {
                if (! isset($result[$consequentId])) {
                    $result[$consequentId] = true;
                    $queue[] = $consequentId;
                }
            }
        }

        return array_map('intval', array_keys($result));
    }

    /**
     * Цепочка алиасов `a → b → c`. Цикл или глубже 10 — доменная ошибка.
     */
    private function followAliases(string $name): string
    {
        $current = $name;

        for ($depth = 0; $depth < self::MAX_ALIAS_DEPTH; $depth++) {
            $target = TagAlias::query()
                ->join('tags', 'tags.id', '=', 'tag_aliases.alias_id')
                ->where('tag_aliases.name', $current)
                ->where('tag_aliases.is_pending', false)
                ->value('tags.name');

            if (! is_string($target) || $target === $current) {
                return $current;
            }

            $current = $target;
        }

        throw ValidationException::withMessages(['tags' => __('common.tag_alias_cycle')]);
    }
}
