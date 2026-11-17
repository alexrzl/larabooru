<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import AppLayout from '@/layouts/app/AppSidebarLayout.svelte';
    import { useAuth } from '@/composables/useAuth';
    import { subscribeEcho } from '@/composables/useEcho';
    import { pushDmail } from '@/stores/notifications';
    import { channels } from '@/types/events';
    import type { BreadcrumbItem } from '@/types';

    let {
        breadcrumbs = [],
        children,
    }: {
        breadcrumbs?: BreadcrumbItem[];
        children?: Snippet;
    } = $props();

    const appName = $derived(page.props.name ?? '');
    const year = new Date().getFullYear();

    const { user } = useAuth();

    // DMail в реальном времени (TZ_DEVELOPER.md 6, ADR-0021): приватный канал
    // `user.{id}`. Подписка пересоздаётся при смене пользователя (вход/выход),
    // отписка — teardown-функция эффекта.
    $effect(() => {
        const current = user();

        if (current === null) {
            return;
        }

        return subscribeEcho(
            'private',
            channels.user(current.id),
            'DmailReceived',
            pushDmail,
        );
    });
</script>

<AppLayout {breadcrumbs}>
    {@render children?.()}

    <footer
        class="border-t border-sidebar-border/70 px-4 py-3 text-center text-xs text-muted-foreground"
    >
        © {year} {appName}
    </footer>
</AppLayout>
