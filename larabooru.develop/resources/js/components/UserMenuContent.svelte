<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import Check from '@lucide/svelte/icons/check';
    import LogOut from '@lucide/svelte/icons/log-out';
    import Mail from '@lucide/svelte/icons/mail';
    import Monitor from '@lucide/svelte/icons/monitor';
    import Moon from '@lucide/svelte/icons/moon';
    import Palette from '@lucide/svelte/icons/palette';
    import Settings from '@lucide/svelte/icons/settings';
    import SlidersHorizontal from '@lucide/svelte/icons/sliders-horizontal';
    import Sun from '@lucide/svelte/icons/sun';
    import UserRound from '@lucide/svelte/icons/user-round';
    import type { Component, SvelteComponent } from 'svelte';
    import {
        DropdownMenuGroup,
        DropdownMenuItem,
        DropdownMenuLabel,
        DropdownMenuSeparator,
    } from '@/components/ui/dropdown-menu';
    import UnreadBadge from '@/components/UnreadBadge.svelte';
    import UserInfo from '@/components/UserInfo.svelte';
    import { themeState } from '@/lib/theme.svelte';
    import { toUrl } from '@/lib/utils';
    import { edit as editAppearance } from '@/routes/appearance';
    import { logout } from '@/routes';
    import { edit } from '@/routes/profile';
    import { t } from '@/stores/locale';
    import { dmailCount } from '@/stores/notifications';
    import type { Appearance, User } from '@/types';

    let {
        user,
    }: {
        user: User;
    } = $props();

    const { appearance, updateAppearance } = themeState();

    /**
     * Непрочитанные ЛС — из стора: его растит WS-событие `DmailReceived`,
     * а стартовое значение кладёт `AppLayout` из `props.dmails.unread` (V14).
     */
    const unreadDmails = $derived($dmailCount);

    type IconComponent =
        | Component<{ class?: string }>
        | (new (...args: any[]) => SvelteComponent<{ class?: string }>);

    /** Режимы день/ночь — те же значения, что и в `AppearanceTabs` (ADR-0022). */
    const modes: {
        value: Appearance;
        Icon: IconComponent;
        labelKey: string;
    }[] = [
        { value: 'light', Icon: Sun, labelKey: 'common.appearance_light' },
        { value: 'dark', Icon: Moon, labelKey: 'common.appearance_dark' },
        {
            value: 'system',
            Icon: Monitor,
            labelKey: 'common.appearance_system',
        },
    ];

    function handleLogout(propsOnClick?: () => void) {
        return () => {
            propsOnClick?.();
            router.flushAll();
        };
    }
</script>

<DropdownMenuLabel class="p-0 font-normal">
    <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
        <UserInfo {user} showEmail={true} />
    </div>
</DropdownMenuLabel>
<DropdownMenuSeparator />
<DropdownMenuGroup>
    <DropdownMenuItem asChild>
        {#snippet children(props)}
            <Link
                class={props.class}
                href="/profile"
                prefetch
                role={props.role}
                onclick={props.onclick}
            >
                <UserRound class="mr-2 h-4 w-4" />
                {$t('common.profile')}
            </Link>
        {/snippet}
    </DropdownMenuItem>
    <DropdownMenuItem asChild>
        {#snippet children(props)}
            <Link
                class={props.class}
                href="/dmails"
                prefetch
                role={props.role}
                onclick={props.onclick}
            >
                <Mail class="mr-2 h-4 w-4" />
                {$t('common.dmails')}
                <UnreadBadge count={unreadDmails} class="ml-auto px-1.5" />
            </Link>
        {/snippet}
    </DropdownMenuItem>
    <DropdownMenuItem asChild>
        {#snippet children(props)}
            <Link
                class={props.class}
                href={toUrl(edit())}
                prefetch
                role={props.role}
                onclick={props.onclick}
            >
                <Settings class="mr-2 h-4 w-4" />
                {$t('common.settings')}
            </Link>
        {/snippet}
    </DropdownMenuItem>
    {#if user.permissions.includes('settings.update')}
        <DropdownMenuItem asChild>
            {#snippet children(props)}
                <Link
                    class={props.class}
                    href="/admin/settings"
                    prefetch
                    role={props.role}
                    onclick={props.onclick}
                >
                    <SlidersHorizontal class="mr-2 h-4 w-4" />
                    {$t('common.site_settings')}
                </Link>
            {/snippet}
        </DropdownMenuItem>
    {/if}
</DropdownMenuGroup>
<DropdownMenuSeparator />
<DropdownMenuGroup>
    <DropdownMenuLabel
        class="px-2 py-1.5 text-xs font-medium text-muted-foreground"
    >
        {$t('common.theme')}
    </DropdownMenuLabel>
    {#each modes as { value, Icon, labelKey } (value)}
        <DropdownMenuItem asChild>
            {#snippet children(props)}
                <button
                    type="button"
                    role="menuitemradio"
                    aria-checked={appearance.value === value}
                    data-test="theme-mode-{value}"
                    class={props.class}
                    onclick={() => {
                        updateAppearance(value);
                        props.onclick?.();
                    }}
                >
                    <Icon class="mr-2 h-4 w-4" />
                    {$t(labelKey)}
                    {#if appearance.value === value}
                        <Check class="ml-auto h-4 w-4" />
                    {/if}
                </button>
            {/snippet}
        </DropdownMenuItem>
    {/each}
    <DropdownMenuItem asChild>
        {#snippet children(props)}
            <Link
                class={props.class}
                href={toUrl(editAppearance())}
                prefetch
                role={props.role}
                onclick={props.onclick}
            >
                <Palette class="mr-2 h-4 w-4" />
                {$t('common.theme_all_schemes')}
            </Link>
        {/snippet}
    </DropdownMenuItem>
</DropdownMenuGroup>
<DropdownMenuSeparator />
<DropdownMenuItem asChild>
    {#snippet children(props)}
        <Link
            class={props.class}
            href={logout()}
            as="button"
            role={props.role}
            onclick={handleLogout(props.onclick)}
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            {$t('common.logout')}
        </Link>
    {/snippet}
</DropdownMenuItem>
