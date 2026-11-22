<?php

namespace App\Services\Tags;

use App\Models\User;

/**
 * Резолв имён тегов (TZ_DEVELOPER.md 4.2, 6.7, AI-Фаза 8: заготовка).
 *
 * Тело реализует разработчик на Фазе 6: нормализация имён (нижний регистр,
 * `_` вместо пробелов), применение алиасов (`tag_aliases`) и импликаций
 * (`tag_implications`), создание отсутствующих тегов с категорией,
 * защита от циклов и лимит тегов на пост.
 * Вызывается из `UpdatePostTagsAction` и загрузки поста.
 *
 * @see docs/pseudocode/Tags/TagResolverService.md
 * @see docs/dev-phase-06.md
 */
final class TagResolverService
{
    /**
     * @param  list<string>  $names
     * @return list<string> итоговые имена тегов (после алиасов и импликаций)
     */
    public function resolve(array $names, ?User $user = null): array
    {
        throw new \LogicException('TODO: реализация разработчиком');
    }
}
