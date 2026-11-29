/**
 * Единый источник навигации (V0, V17): шапка (`AppSidebarHeader`) и сайдбар
 * (`AppSidebar`) берут пункты отсюда, поэтому набор ссылок и права не могут
 * разойтись.
 *
 * `titleKey` — ключ перевода: компонент вызывает `$t(item.titleKey)`, поэтому
 * при смене языка подписи обновляются без перезагрузки.
 *
 * `requires` — право spatie из `auth.user.permissions`; `null` — пункт виден
 * всем. Иконки lucide в `.ts` не храним: Svelte-компоненты подключаются в
 * разметке и сопоставляются по `href` (см. `AppSidebar`/`AppSidebarHeader`).
 */

export type NavigationItem = {
    /** Ключ перевода (`common.*`) — переводится через `$t` в компоненте. */
    titleKey: string;
    href: string;
    /** Право, без которого пункт не показывается; `null` — для всех. */
    requires: string | null;
};

/** Контент-меню: в шапке с `lg`, в сайдбаре — до `lg` (V0). */
export const contentNav: readonly NavigationItem[] = [
    { titleKey: 'common.home', href: '/', requires: null },
    { titleKey: 'common.posts', href: '/posts', requires: null },
    { titleKey: 'common.tags', href: '/tags', requires: null },
    { titleKey: 'common.forum', href: '/forum', requires: null },
    { titleKey: 'common.pools', href: '/pools', requires: null },
];

/**
 * «Модерация»: те же права, что были в шапке до выноса (V13 — обработчик
 * закрытия меню прокидывается в компоненте, здесь только данные).
 */
export const moderationNav: readonly NavigationItem[] = [
    {
        titleKey: 'common.admin_users',
        href: '/admin/users',
        requires: 'users.view',
    },
    {
        titleKey: 'common.admin_bans',
        href: '/admin/bans',
        requires: 'users.ban',
    },
    {
        titleKey: 'common.admin_ip_bans',
        href: '/admin/ip-bans',
        requires: 'users.ban',
    },
    {
        titleKey: 'common.comments_moderation',
        href: '/comments',
        requires: 'comments.moderate',
    },
    {
        titleKey: 'common.notes_moderation',
        href: '/notes',
        requires: 'comments.moderate',
    },
    {
        titleKey: 'common.flagged_posts',
        href: '/admin/flagged',
        requires: 'moderation.view.queue',
    },
    {
        titleKey: 'common.jobs',
        href: '/admin/jobs',
        requires: 'jobs.view',
    },
    {
        titleKey: 'common.analytics',
        href: '/admin/analytics',
        requires: 'analytics.view',
    },
    {
        titleKey: 'common.site_settings',
        href: '/admin/settings',
        requires: 'settings.update',
    },
];

/** Пункты, доступные пользователю; `can` — из `useAuth()`. */
export function visibleNavItems(
    items: readonly NavigationItem[],
    can: (permission: string) => boolean,
): NavigationItem[] {
    return items.filter((item) => item.requires === null || can(item.requires));
}
