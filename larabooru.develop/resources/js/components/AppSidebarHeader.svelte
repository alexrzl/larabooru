<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import Ban from '@lucide/svelte/icons/ban';
    import ChartLine from '@lucide/svelte/icons/chart-line';
    import Flag from '@lucide/svelte/icons/flag';
    import ImageIcon from '@lucide/svelte/icons/image';
    import Layers from '@lucide/svelte/icons/layers';
    import LayoutGrid from '@lucide/svelte/icons/layout-grid';
    import ListChecks from '@lucide/svelte/icons/list-checks';
    import MessagesSquare from '@lucide/svelte/icons/messages-square';
    import Settings from '@lucide/svelte/icons/settings';
    import ShieldOff from '@lucide/svelte/icons/shield-off';
    import StickyNote from '@lucide/svelte/icons/sticky-note';
    import Tags from '@lucide/svelte/icons/tags';
    import UserRound from '@lucide/svelte/icons/user-round';
    import Users from '@lucide/svelte/icons/users';
    import Breadcrumbs from '@/components/Breadcrumbs.svelte';
    import NotificationBell from '@/components/NotificationBell.svelte';
    import ThemeToggle from '@/components/ThemeToggle.svelte';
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
    import { t } from '@/stores/locale';
    import type { BreadcrumbItem, NavItem } from '@/types';

    /**
     * Верхняя панель: контент-меню и «Модерация ▾», справа — тема, аккаунт,
     * уведомления (согласовано 2026-11-27). Навигация больше не дублируется
     * в сайдбаре: там поиск и теги.
     */
    let { breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItem[] } = $props();

    const auth = $derived(page.props.auth);
    const url = currentUrlState();
    const { user } = useAuth();

    const can = (permission: string): boolean =>
        user()?.permissions.includes(permission) ?? false;

    const activeItemStyles = 'bg-accent text-accent-foreground';

    const contentNav: NavItem[] = $derived([
        { title: $t('common.home'), href: '/', icon: LayoutGrid },
        { title: $t('common.posts'), href: '/posts', icon: ImageIcon },
        { title: $t('common.tags'), href: '/tags', icon: Tags },
        { title: $t('common.forum'), href: '/forum', icon: MessagesSquare },
        { title: $t('common.pools'), href: '/pools', icon: Layers },
    ]);

    const moderationNav: NavItem[] = $derived.by(() => {
        const items: NavItem[] = [];

        if (can('users.view')) {
            items.push({
                title: $t('common.admin_users'),
                href: '/admin/users',
                icon: Users,
            });
        }

        if (can('users.ban')) {
            items.push({
                title: $t('common.admin_bans'),
                href: '/admin/bans',
                icon: Ban,
            });
            items.push({
                title: $t('common.admin_ip_bans'),
                href: '/admin/ip-bans',
                icon: ShieldOff,
            });
        }

        if (can('comments.moderate')) {
            items.push({
                title: $t('common.comments_moderation'),
                href: '/comments',
                icon: Flag,
            });
            items.push({
                title: $t('common.notes_moderation'),
                href: '/notes',
                icon: StickyNote,
            });
        }

        if (can('moderation.view.queue')) {
            items.push({
                title: $t('common.flagged_posts'),
                href: '/admin/flagged',
                icon: Flag,
            });
        }

        if (can('jobs.view')) {
            items.push({
                title: $t('common.jobs'),
                href: '/admin/jobs',
                icon: ListChecks,
            });
        }

        if (can('analytics.view')) {
            items.push({
                title: $t('common.analytics'),
                href: '/admin/analytics',
                icon: ChartLine,
            });
        }

        if (can('settings.update')) {
            items.push({
                title: $t('common.site_settings'),
                href: '/admin/settings',
                icon: Settings,
            });
        }

        return items;
    });

    const unreadDmails = $derived(
        Number(
            (page.props.dmails as { unread?: number } | undefined)?.unread ?? 0,
        ),
    );
</script>

<header
    class="border-sidebar-border/70 flex h-16 shrink-0 items-center gap-2 border-b px-4 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12"
>
    <SidebarTrigger class="-ml-1" />

    {#if breadcrumbs && breadcrumbs.length > 0}
        <Breadcrumbs {breadcrumbs} />
    {/if}

    <nav class="ml-2 hidden items-center gap-0.5 lg:flex">
        {#each contentNav as item (item.href)}
            <Link
                href={item.href}
                class="hover:bg-accent rounded-md px-2.5 py-1.5 text-sm font-medium {url.whenCurrentUrl(
                    item.href,
                    url.currentUrl,
                    activeItemStyles,
                    '',
                ) ?? ''}"
            >
                {item.title}
            </Link>
        {/each}

        {#if moderationNav.length > 0}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    {#snippet children(props)}
                        <button
                            type="button"
                            class="text-muted-foreground hover:bg-accent hover:text-foreground rounded-md px-2.5 py-1.5 text-sm font-medium"
                            data-test="moderation-menu"
                            onclick={props.onclick}
                            aria-expanded={props['aria-expanded']}
                        >
                            {$t('common.moderation')} ▾
                        </button>
                    {/snippet}
                </DropdownMenuTrigger>
                <DropdownMenuContent align="start" class="w-60">
                    {#each moderationNav as item (item.href)}
                        <DropdownMenuItem asChild>
                            {#snippet children(props)}
                                <Link class={props.class} href={item.href}>
                                    {#if item.icon}
                                        <item.icon class="mr-2 h-4 w-4" />
                                    {/if}
                                    {item.title}
                                </Link>
                            {/snippet}
                        </DropdownMenuItem>
                    {/each}
                </DropdownMenuContent>
            </DropdownMenu>
        {/if}
    </nav>

    <div class="ml-auto flex items-center gap-2">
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
                            class="focus-within:ring-primary relative size-9 rounded-full p-0.5 focus-within:ring-2"
                            onclick={props.onclick}
                            aria-expanded={props['aria-expanded']}
                            data-state={props['data-state']}
                            aria-label={$t('common.account')}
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

                            {#if unreadDmails > 0}
                                <span
                                    class="bg-primary text-primary-foreground absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-semibold"
                                    data-test="account-dmail-badge"
                                >
                                    {unreadDmails}
                                </span>
                            {/if}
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
