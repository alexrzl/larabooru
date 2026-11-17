/**
 * Пагинация (TZ_DEVELOPER.md 7.2, ADR-0009).
 *
 * В проекте принят **курсорный** вариант: `next_cursor` / `prev_cursor` /
 * `has_more` — тот же контракт, что отдаёт API v1 (`meta` в JSON:API-документе).
 * Page-number пагинация не используется: смещение «плывёт» при вставках.
 */
export type CursorPaginationMeta = {
    next_cursor: string | null;
    prev_cursor: string | null;
    has_more: boolean;
};

/** Ссылки пагинации (могут отсутствовать: `prev` на первой странице, `next` на последней). */
export type CursorPaginationLinks = {
    next?: string | null;
    prev?: string | null;
};
