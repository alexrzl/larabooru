/**
 * Теги (TZ_DEVELOPER.md 4.3, ADR-0010).
 *
 * Категории — единственный источник правды для цветов Badge/TagPill и для
 * фильтра автодополнения; порядок совпадает с `Tag::CATEGORY_*` на бэкенде.
 */
export type TagCategory =
    | 'general'
    | 'artist'
    | 'copyright'
    | 'character'
    | 'meta';

export const TAG_CATEGORIES: TagCategory[] = [
    'general',
    'artist',
    'copyright',
    'character',
    'meta',
];

/** Подсказка автодополнения (`TagResource`, `/api/v1/tags/autocomplete`). */
export type TagSuggestion = {
    id: number;
    name: string;
    category: TagCategory;
    post_count: number;
};
