/**
 * Типы полосы пула на странице поста (волна 9, docs/design/pools/SPEC.md §6).
 * Зеркалят props, которые собирает `App\Services\Posts\PostRailService`.
 */
export type RailThumb = {
    id: number;
    ulid: string;
    /** Адрес поста по правилу D-1 (числовой для публичного, ULID для остальных). */
    url: string;
    preview_url: string | null;
    rating: string;
    is_current: boolean;
};

export type RailNeighbor = {
    id: number;
    ulid: string;
    /** Адрес поста по правилу D-1. */
    url: string;
};

export type RailPool = {
    ulid: string;
    name: string;
    /** 1-based позиция текущего поста среди видимых. */
    position: number;
    /** Всего видимых постов в пуле. */
    total: number;
    /** Окно вокруг текущего, в порядке пула. */
    posts: RailThumb[];
    prev: RailNeighbor | null;
    next: RailNeighbor | null;
};

export type RailKinship = {
    parent: RailThumb | null;
    children: RailThumb[];
    children_total: number;
    siblings_count: number;
};

export type RailPoolChip = {
    ulid: string;
    name: string;
};

/** Тело DELETE поста при удалении через мастер (волна 20). */
export type DeletePostPayload = {
    family_action: 'keep' | 'reparent';
    new_parent_ulid: string | null;
    pool_actions: { ulid: string; action: 'keep' | 'clear' | 'delete' }[];
};
