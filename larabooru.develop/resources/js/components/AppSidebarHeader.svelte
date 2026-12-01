<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import Ban from '@lucide/svelte/icons/ban';
    import ChartLine from '@lucide/svelte/icons/chart-line';
    import ChevronDown from '@lucide/svelte/icons/chevron-down';
    import Flag from '@lucide/svelte/icons/flag';
    import ListChecks from '@lucide/svelte/icons/list-checks';
    import Settings from '@lucide/svelte/icons/settings';
    import ShieldOff from '@lucide/svelte/icons/shield-off';
    import StickyNote from '@lucide/svelte/icons/sticky-note';
    import UserRound from '@lucide/svelte/icons/user-round';
    import Users from '@lucide/svelte/icons/users';
    import Breadcrumbs from '@/components/Breadcrumbs.svelte';
    import NotificationBell from '@/components/NotificationBell.svelte';
    import ThemeToggle from '@/components/ThemeToggle.svelte';
    import UnreadBadge from '@/components/UnreadBadge.svelte';
    import UserMenuContent from '@/components/UserMenuContent.svelte';
    import {
        Avatar,
        AvatarFallback,
        AvatarImage,
    } from '@/components/ui/avatar';
    import { Button } from '@/components/ui/button';
    import {
        DropdownMenu,
        DropdownMenuContent,
        DropdownMenuItem,
        DropdownMenuTrigger,
    } from '@/components/ui/dropdown-menu';
    import { SidebarTrigger } from '@/components/ui/sidebar';
    import { useAuth } from '@/composables/useAuth';
    import { currentUrlState } from '@/lib/currentUrl.svelte';
    import {
        contentNav,
        moderationNav,
        visibleNavItems,
    } from '@/lib/navigation';
    import { t } from '@/stores/locale';
    import { dmailCount } from '@/stores/notifications';
    import type { BreadcrumbItem, NavIcon } from '@/types';

    /**
     * Верхняя панель: контент-меню и «Модерация ▾», справа — тема, аккаунт,
     * уведомления (согласовано 2026-11-27).
     *
     * Пункты берутся из `lib/navigation` (V0): тот же источник использует
     * `AppSidebar`, поэтому права и состав ссылок не расходятся. Само меню
     * живёт в шапке с `lg`, ниже — в сайдбаре (`lg:hidden`-группа).
     */
    let { breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItem[] } = $props();

    const auth = $derived(page.props.auth);
    const url = currentUrlState();
    const { can } = useAuth();

    const activeItemStyles = 'bg-accent text-accent-foreground';

    /** Иконки «Модерации» по `href`: lucide-компоненты — только в разметке. */
    const moderationIcons: Record<string, NavIcon> = {
        '/admin/users': Users,
        '/admin/bans': Ban,
        '/admin/ip-bans': ShieldOff,
        '/comments': Flag,
        '/notes': StickyNote,
        '/admin/flagged': Flag,
        '/admin/jobs': ListChecks,
        '/admin/analytics': ChartLine,
        '/admin/settings': Settings,
    };

    const contentNavItems = $derived(visibleNavItems(contentNav, can));
    const moderationNavItems = $derived(
        visibleNavItems(moderationNav, can).map((item) => ({
            ...item,
            icon: moderationIcons[item.href],
        })),
    );

    /** Источник истины — стор: его растит WS-событие `DmailReceived` (V14). */
    const unreadDmails = $derived($dmailCount);
</script>

<header
    class="border-sidebar-border/70 flex h-16 shrink-0 items-center gap-1 border-b px-2 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 sm:gap-2 sm:px-4 motion-reduce:transition-none"
>
    <SidebarTrigger class="-ml-1" />

    {#if breadcrumbs && breadcrumbs.length > 0}
        <Breadcrumbs {breadcrumbs} />
    {/if}

    <nav
        class="ml-2 hidden items-center gap-0.5 lg:flex"
        aria-label={$t('common.navigation')}
    >
        {#each contentNavItems as item (item.href)}
            {@const isActive = url.isCurrentUrl(item.href, url.currentUrl)}
            <Link
                href={item.href}
                aria-current={isActive ? 'page' : undefined}
                class="hover:bg-accent inline-flex min-h-11 items-center rounded-md px-2.5 text-sm font-medium {isActive
                    ? activeItemStyles
                    : ''}"
            >
                {$t(item.titleKey)}
            </Link>
        {/each}

        {#if moderationNavItems.length > 0}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    {#snippet children(props)}
                        <button
                            type="button"
                            class="text-muted-foreground hover:bg-accent hover:text-foreground inline-flex min-h-11 items-center gap-1 rounded-md px-2.5 text-sm font-medium"
                            data-test="moderation-menu"
                            aria-haspopup={props['aria-haspopup']}
                            aria-expanded={props['aria-expanded']}
                            data-state={props['data-state']}
                            onclick={props.onclick}
                        >
                            {$t('common.moderation')}
                            <!-- Иконка вместо текстового «▾» (V10). -->
                            <ChevronDown class="size-3.5" aria-hidden="true" />
                        </button>
                    {/snippet}
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="w-60">
                    {#each moderationNavItems as item (item.href)}
                        <DropdownMenuItem asChild>
                            {#snippet children(props)}
                                <Link
                                    class={props.class}
                                    href={item.href}
                                    role={props.role}
                                    onclick={props.onclick}
                                    aria-current={url.isCurrentUrl(
                                        item.href,
                                        url.currentUrl,
                                    )
                                        ? 'page'
                                        : undefined}
                                >
                                    {#if item.icon}
                                        <item.icon class="mr-2 h-4 w-4" />
                                    {/if}
                                    {$t(item.titleKey)}
                                </Link>
                            {/snippet}
                        </DropdownMenuItem>
                    {/each}
                </DropdownMenuContent>
            </DropdownMenu>
        {/if}
    </nav>

    <div class="ml-auto flex items-center gap-1 sm:gap-2">
        <ThemeToggle />

        {#if auth.user}
            <NotificationBell />
        {/if}

        {#if !auth.user}
            <!-- Гость: вход и регистрация вместо меню аккаунта (2026-11-27). -->
            <Button variant="ghost" size="sm" asChild>
                {#snippet children(props)}
                    <Link href="/login" {...props} data-test="header-login">
                        {$t('auth.log_in')}
                    </Link>
                {/snippet}
            </Button>
            <Button size="sm" asChild>
                {#snippet children(props)}
                    <Link
                        href="/register"
                        {...props}
                        data-test="header-register"
                    >
                        {$t('auth.sign_up')}
                    </Link>
                {/snippet}
            </Button>
        {:else}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    {#snippet children(props)}
                        <Button
                            variant="ghost"
                            size="icon"
                            class="focus-within:ring-primary relative size-11 rounded-full p-0.5 focus-within:ring-2"
                            aria-haspopup={props['aria-haspopup']}
                            aria-expanded={props['aria-expanded']}
                            data-state={props['data-state']}
                            onclick={props.onclick}
                            aria-label={unreadDmails > 0
                                ? $t('common.account_unread', {
                                      count: unreadDmails,
                                  })
                                : $t('common.account')}
                            data-test="account-menu"
                        >
                            <Avatar class="size-8 overflow-hidden rounded-full">
                                {#if auth.user?.avatar}
                                    <AvatarImage
                                        src={auth.user.avatar}
                                        alt={auth.user?.name ?? ''}
                                    />
                                {/if}
                                <AvatarFallback
                                    class="bg-neutral-200 dark:bg-neutral-700"
                                >
                                    <!-- Пока аватар не загружен — иконка пользователя,
                                     чтобы меню аккаунта было узнаваемо. -->
                                    <UserRound class="size-4" />
                                </AvatarFallback>
                            </Avatar>

                            <UnreadBadge
                                count={unreadDmails}
                                class="absolute -top-0.5 -right-0.5"
                                testId="account-dmail-badge"
                            />
                        </Button>
                    {/snippet}
                </DropdownMenuTrigger>

                <DropdownMenuContent align="end" class="w-60">
                    {#if auth.user}
                        <UserMenuContent user={auth.user} />
                    {/if}
                </DropdownMenuContent>
            </DropdownMenu>
        {/if}
    </div>
</header>
