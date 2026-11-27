<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import BookOpen from '@lucide/svelte/icons/book-open';
    import FolderGit2 from '@lucide/svelte/icons/folder-git-2';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import SidebarSearch from '@/components/SidebarSearch.svelte';
    import SidebarTags from '@/components/SidebarTags.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
    } from '@/components/ui/sidebar';
    import { toUrl } from '@/lib/utils';
    import { dashboard } from '@/routes';
    import type { NavItem } from '@/types';

    /**
     * Левый сайдбар: поиск (только главная/`/posts`) и теги.
     *
     * Навигация и аккаунт переехали в шапку (`AppHeader`) — согласовано
     * 2026-11-27: теги получают максимум места, а меню не дублируется.
     */
    let { children }: { children?: Snippet } = $props();

    const footerNavItems: NavItem[] = [
        {
            title: 'Repository',
            href: 'https://github.com/alexrzl/larabooru',
            icon: FolderGit2,
        },
        {
            title: 'Documentation',
            href: 'https://laravel.com/docs',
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
                        <Link {...props} href={toUrl(dashboard())} class={props.class}>
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
        <SidebarSearch />
    </SidebarHeader>

    <SidebarContent>
        <SidebarTags />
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
                                <span>{item.title}</span>
                            </a>
                        {/snippet}
                    </SidebarMenuButton>
                </SidebarMenuItem>
            {/each}
        </SidebarMenu>
    </SidebarFooter>
</Sidebar>
