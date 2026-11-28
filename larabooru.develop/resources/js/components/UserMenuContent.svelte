<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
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
    import UserInfo from '@/components/UserInfo.svelte';
    import { themeState } from '@/lib/theme.svelte';
    import { toUrl } from '@/lib/utils';
    import { edit as editAppearance } from '@/routes/appearance';
    import { logout } from '@/routes';
    import { edit } from '@/routes/profile';
    import { t } from '@/stores/locale';
    import type { Appearance, User } from '@/types';

    let {
        user,
    }: {
        user: User;
    } = $props();

    const { appearance, updateAppearance } = themeState();

    /** Непрочитанные ЛС — бейдж в меню аккаунта (shared-prop `dmails`). */
    const unreadDmails = $derived(
        Number(
            (page.props.dmails as { unread?: number } | undefined)?.unread ?? 0,
        ),
    );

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
                onclick={props.onClick}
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
                onclick={props.onClick}
            >
                <Mail class="mr-2 h-4 w-4" />
                {$t('common.dmails')}
                {#if unreadDmails > 0}
                    <span
                        class="bg-primary text-primary-foreground ml-auto rounded-full px-1.5 text-[10px] font-semibold"
                    >
                        {unreadDmails}
                    </span>
                {/if}
            </Link>
        {/snippet}
    </DropdownMenuItem>
    <DropdownMenuItem asChild>
        {#snippet children(props)}
            <Link
                class={props.class}
                href={toUrl(edit())}
                prefetch
                onclick={props.onClick}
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
                    onclick={props.onClick}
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
                        props.onClick?.();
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
                onclick={props.onClick}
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
            onclick={handleLogout(props.onClick)}
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            {$t('common.logout')}
        </Link>
    {/snippet}
</DropdownMenuItem>
