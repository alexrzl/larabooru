<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import Ban from '@lucide/svelte/icons/ban';
    import BookOpen from '@lucide/svelte/icons/book-open';
    import ChartLine from '@lucide/svelte/icons/chart-line';
    import Flag from '@lucide/svelte/icons/flag';
    import FolderGit2 from '@lucide/svelte/icons/folder-git-2';
    import ImageIcon from '@lucide/svelte/icons/image';
    import Layers from '@lucide/svelte/icons/layers';
    import LayoutGrid from '@lucide/svelte/icons/layout-grid';
    import ListChecks from '@lucide/svelte/icons/list-checks';
    import MessagesSquare from '@lucide/svelte/icons/messages-square';
    import Settings from '@lucide/svelte/icons/settings';
    import ShieldOff from '@lucide/svelte/icons/shield-off';
    import StickyNote from '@lucide/svelte/icons/sticky-note';
    import Tags from '@lucide/svelte/icons/tags';
    import Users from '@lucide/svelte/icons/users';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import SidebarSearch from '@/components/SidebarSearch.svelte';
    import SidebarTags from '@/components/SidebarTags.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarGroup,
        SidebarGroupLabel,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
        useSidebar,
    } from '@/components/ui/sidebar';
    import { useAuth } from '@/composables/useAuth';
    import { currentUrlState } from '@/lib/currentUrl.svelte';
    import {
        contentNav,
        moderationNav,
        visibleNavItems,
    } from '@/lib/navigation';
    import { toUrl } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import type { NavIcon, NavItem } from '@/types';

    /**
     * Левый сайдбар: логотип, поиск (только главная/`/posts`), навигация до
     * `lg` и теги.
     *
     * На `lg` и шире меню живёт в шапке (`AppSidebarHeader`), а ниже — здесь:
     * с 768 до 1023 px шапка меню не показывает, поэтому `lg:hidden`-группа
     * остаётся единственным входом на /posts, /tags, /forum, /pools и в
     * «Модерацию» (V0). Пункты — из `lib/navigation`, чтобы права и состав
     * ссылок совпадали с шапкой.
     *
     * В свёрнутом режиме (`collapsible="icon"`) поиск и теги скрываются:
     * в полосе 3rem они обрезались (V17).
     */
    let { children }: { children?: Snippet } = $props();

    const url = currentUrlState();
    const { can } = useAuth();
    const { isMobile, setOpenMobile } = useSidebar();

    /**
     * Навигация из мобильной шторки закрывает её: `SidebarProvider` живёт в
     * layout и переживает переход, иначе меню оставалось поверх новой
     * страницы (V0 — «мобильная навигация должна работать»).
     */
    const currentUrl = $derived(page.url);

    $effect(() => {
        // Читаем URL: эффект должен срабатывать на переход, а не на открытие.
        const navigationTarget = currentUrl;

        if (navigationTarget !== '' && isMobile()) {
            setOpenMobile(false);
        }
    });

    /** Иконки по `href`: lucide-компоненты — только в разметке, не в `lib`. */
    const navIcons: Record<string, NavIcon> = {
        '/': LayoutGrid,
        '/posts': ImageIcon,
        '/tags': Tags,
        '/forum': MessagesSquare,
        '/pools': Layers,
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

    const withIcons = (items: ReturnType<typeof visibleNavItems>) =>
        items.map((item) => ({ ...item, icon: navIcons[item.href] }));

    const contentNavItems = $derived(
        withIcons(visibleNavItems(contentNav, can)),
    );
    const moderationNavItems = $derived(
        withIcons(visibleNavItems(moderationNav, can)),
    );

    const footerNavItems: NavItem[] = [
        {
            title: 'common.repository',
            href: 'https://github.com/alexrzl/larabooru',
            icon: FolderGit2,
        },
        {
            title: 'common.documentation',
            href: 'https://github.com/alexrzl/larabooru/tree/main/docs',
            icon: BookOpen,
        },
    ];
</script>

<Sidebar collapsible="icon" variant="inset">
    <SidebarHeader>
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton size="lg" asChild>
                    {#snippet children(props)}
                        <Link {...props} href="/" class={props.class}>
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
        <div class="group-data-[collapsible=icon]:hidden">
            <SidebarSearch />
        </div>
    </SidebarHeader>

    <SidebarContent>
        <!-- Навигация ниже `lg`: на телефоне — в шторке, на планшете — в самой панели. -->
        <SidebarGroup class="lg:hidden">
            <SidebarGroupLabel>{$t('common.navigation')}</SidebarGroupLabel>
            <SidebarMenu>
                {#each contentNavItems as item (item.href)}
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            asChild
                            isActive={url.isCurrentUrl(
                                item.href,
                                url.currentUrl,
                            )}
                            tooltip={$t(item.titleKey)}
                        >
                            {#snippet children(props)}
                                <Link
                                    {...props}
                                    href={toUrl(item.href)}
                                    class={props.class}
                                    aria-current={url.isCurrentUrl(
                                        item.href,
                                        url.currentUrl,
                                    )
                                        ? 'page'
                                        : undefined}
                                >
                                    {#if item.icon}
                                        <item.icon class="size-4 shrink-0" />
                                    {/if}
                                    <span>{$t(item.titleKey)}</span>
                                </Link>
                            {/snippet}
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                {/each}
            </SidebarMenu>

            {#if moderationNavItems.length > 0}
                <SidebarGroupLabel class="mt-2">
                    {$t('common.moderation')}
                </SidebarGroupLabel>
                <SidebarMenu>
                    {#each moderationNavItems as item (item.href)}
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                isActive={url.isCurrentUrl(
                                    item.href,
                                    url.currentUrl,
                                )}
                                tooltip={$t(item.titleKey)}
                            >
                                {#snippet children(props)}
                                    <Link
                                        {...props}
                                        href={toUrl(item.href)}
                                        class={props.class}
                                        aria-current={url.isCurrentUrl(
                                            item.href,
                                            url.currentUrl,
                                        )
                                            ? 'page'
                                            : undefined}
                                    >
                                        {#if item.icon}
                                            <item.icon
                                                class="size-4 shrink-0"
                                            />
                                        {/if}
                                        <span>{$t(item.titleKey)}</span>
                                    </Link>
                                {/snippet}
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    {/each}
                </SidebarMenu>
            {/if}
        </SidebarGroup>

        <div class="group-data-[collapsible=icon]:hidden">
            <SidebarTags />
        </div>
    </SidebarContent>

    <SidebarFooter class="hidden lg:block">
        <SidebarMenu>
            {#each footerNavItems as item (toUrl(item.href))}
                <SidebarMenuItem>
                    <SidebarMenuButton asChild>
                        {#snippet children(props)}
                            <a
                                {...props}
                                href={toUrl(item.href)}
                                target="_blank"
                                rel="noopener noreferrer"
                                class={props.class}
                            >
                                {#if item.icon}
                                    <item.icon class="size-4" />
                                {/if}
                                <span>{$t(item.title)}</span>
                            </a>
                        {/snippet}
                    </SidebarMenuButton>
                </SidebarMenuItem>
            {/each}
        </SidebarMenu>
    </SidebarFooter>
</Sidebar>
