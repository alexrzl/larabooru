<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import Ban from '@lucide/svelte/icons/ban';
    import BookOpen from '@lucide/svelte/icons/book-open';
    import ChartLine from '@lucide/svelte/icons/chart-line';
    import Flag from '@lucide/svelte/icons/flag';
    import FolderGit2 from '@lucide/svelte/icons/folder-git-2';
    import ImageIcon from '@lucide/svelte/icons/image';
    import Layers from '@lucide/svelte/icons/layers';
    import LayoutGrid from '@lucide/svelte/icons/layout-grid';
    import ListChecks from '@lucide/svelte/icons/list-checks';
    import Mail from '@lucide/svelte/icons/mail';
    import MessagesSquare from '@lucide/svelte/icons/messages-square';
    import Palette from '@lucide/svelte/icons/palette';
    import Settings from '@lucide/svelte/icons/settings';
    import ShieldOff from '@lucide/svelte/icons/shield-off';
    import StickyNote from '@lucide/svelte/icons/sticky-note';
    import Tags from '@lucide/svelte/icons/tags';
    import UserRound from '@lucide/svelte/icons/user-round';
    import Users from '@lucide/svelte/icons/users';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import NavFooter from '@/components/NavFooter.svelte';
    import NavMain from '@/components/NavMain.svelte';
    import NavUser from '@/components/NavUser.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
    } from '@/components/ui/sidebar';
    import { useAuth } from '@/composables/useAuth';
    import { toUrl } from '@/lib/utils';
    import { dashboard } from '@/routes';
    import { t } from '@/stores/locale';
    import { dmailCount } from '@/stores/notifications';
    import type { NavItem } from '@/types';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    const { user } = useAuth();

    /** Админка и модерация — по правам из `auth.user.permissions`. */
    const can = (permission: string): boolean => user()?.permissions.includes(permission) ?? false;

    const mainNavItems = $derived.by((): NavItem[] => {
        const items: NavItem[] = [
            { title: $t('common.dashboard'), href: '/dashboard', icon: LayoutGrid },
            { title: $t('common.posts'), href: '/posts', icon: ImageIcon },
            { title: $t('common.tags'), href: '/tags', icon: Tags },
            { title: $t('common.artists'), href: '/artists', icon: Palette },
            { title: $t('common.forum'), href: '/forum', icon: MessagesSquare },
            { title: $t('common.pools'), href: '/pools', icon: Layers },
            { title: $t('common.dmails'), href: '/dmails', icon: Mail, badge: $dmailCount },
            { title: $t('common.profile'), href: '/profile', icon: UserRound },
        ];

        if (can('users.view')) {
            items.push({ title: $t('common.admin_users'), href: '/admin/users', icon: Users });
        }

        if (can('users.ban')) {
            items.push({ title: $t('common.admin_bans'), href: '/admin/bans', icon: Ban });
            items.push({
                title: $t('common.admin_ip_bans'),
                href: '/admin/ip-bans',
                icon: ShieldOff,
            });
        }

        if (can('comments.moderate')) {
            items.push({ title: $t('common.comments_moderation'), href: '/comments', icon: Flag });
            items.push({ title: $t('common.notes_moderation'), href: '/notes', icon: StickyNote });
        }

        if (can('moderation.view.queue')) {
            items.push({ title: $t('common.flagged_posts'), href: '/admin/flagged', icon: Flag });
        }

        if (can('jobs.view')) {
            items.push({ title: $t('common.jobs'), href: '/admin/jobs', icon: ListChecks });
        }

        if (can('analytics.view')) {
            items.push({ title: $t('common.analytics'), href: '/admin/analytics', icon: ChartLine });
        }

        if (can('settings.update')) {
            items.push({ title: $t('common.settings'), href: '/admin/settings', icon: Settings });
        }

        return items;
    });

    const footerNavItems: NavItem[] = [
        {
            title: 'Repository',
            href: 'https://github.com/laravel/svelte-starter-kit',
            icon: FolderGit2,
        },
        {
            title: 'Documentation',
            href: 'https://laravel.com/docs/starter-kits#svelte',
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
                        <Link
                            {...props}
                            href={toUrl(dashboard())}
                            class={props.class}
                        >
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarHeader>

    <SidebarContent>
        <NavMain items={mainNavItems} />
    </SidebarContent>

    <SidebarFooter>
        <NavFooter items={footerNavItems} />
        <NavUser />
    </SidebarFooter>
</Sidebar>
{@render children?.()}
