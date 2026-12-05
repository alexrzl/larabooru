<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import type { Snippet } from 'svelte';
    import FocusFirstError from '@/components/FocusFirstError.svelte';
    import SkipLink from '@/components/SkipLink.svelte';
    import AppLayout from '@/layouts/app/AppSidebarLayout.svelte';
    import { useAuth } from '@/composables/useAuth';
    import { subscribeEcho } from '@/composables/useEcho';
    import { dmailCount, pushDmail } from '@/stores/notifications';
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
    // D3: версия выкладки (APP_VERSION) — стейл-образ видно в подвале.
    const appVersion = $derived(page.props.version ?? '');
    const year = new Date().getFullYear();

    const { user } = useAuth();

    type ExternalAnalytics = {
        enabled: boolean;
        provider: string;
        url: string;
        domain: string;
        integrity: string;
        allowed_hosts: string[];
    };

    /**
     * Внешняя аналитика (Dev-ФАЗА 8.4): Plausible/Umami подключаются скриптом
     * только когда бэкенд прислал `analytics.enabled` (prod + конфиг).
     *
     * С15 пост-ревью 2026-11-23: адрес скрипта приходит из конфига оператора,
     * поэтому хост сверяется с allowlist, а при заданном `integrity` скрипт
     * подключается с SRI (`crossorigin`).
     */
    function injectExternalAnalytics(): void {
        const config = page.props.analytics as ExternalAnalytics | undefined;

        if (
            !config?.enabled ||
            config.url === '' ||
            document.querySelector('script[data-analytics-external]') !== null
        ) {
            return;
        }

        let parsed: URL;

        try {
            parsed = new URL(config.url);
        } catch {
            return;
        }

        const allowedHosts = config.allowed_hosts ?? [];

        if (allowedHosts.length > 0 && !allowedHosts.includes(parsed.host)) {
            return;
        }

        const base = config.url.replace(/\/$/, '');
        const script = document.createElement('script');
        script.defer = true;
        script.dataset.analyticsExternal = 'true';

        if (config.integrity !== '') {
            script.integrity = config.integrity;
            script.crossOrigin = 'anonymous';
        }

        if (config.provider === 'umami') {
            script.src = `${base}/script.js`;
            script.dataset.websiteId = config.domain;
        } else {
            script.src = `${base}/js/script.js`;
            script.dataset.domain = config.domain;
        }

        document.head.appendChild(script);
    }

    // Скрипт подключаем один раз за сессию страницы.
    $effect(() => {
        if (page.props.analytics) {
            untrack(injectExternalAnalytics);
        }
    });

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

    /**
     * Стартовое значение счётчика — из shared-prop `dmails.unread`: без этого
     * бейдж у «Личных сообщений» появлялся только после live-события и
     * пропадал при перезагрузке страницы.
     */
    $effect(() => {
        dmailCount.set(Number(page.props.dmails?.unread ?? 0));
    });
</script>

<SkipLink />
<FocusFirstError />
<AppLayout {breadcrumbs}>
    <!--
        Единый контейнер приложения: боковые отступы и максимальная ширина задаются
        здесь, а не на каждой странице (иначе часть страниц прилипает к краям).
        Шапка (`AppSidebarHeader`) остаётся во всю ширину — контейнер её не касается.
    -->
    <div class="mx-auto w-full max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
        {@render children?.()}
    </div>

    <footer
        class="border-t border-sidebar-border/70 px-4 py-3 text-center text-xs text-muted-foreground"
    >
        © {year}
        {appName}
        {#if appVersion !== ''}
            <span class="text-muted-foreground">· v{appVersion}</span>
        {/if}
    </footer>
</AppLayout>
