<script lang="ts">
    import type { Snippet } from 'svelte';

    let {
        title = '',
        /** Абсолютный канонический адрес (только для публичных страниц). */
        canonical,
        /** Закрыть страницу от индексации (`meta robots=noindex`). */
        noindex = false,
        children,
    }: {
        title?: string;
        canonical?: string | null;
        noindex?: boolean;
        children?: Snippet;
    } = $props();

    const appName = import.meta.env.VITE_APP_NAME || 'Laravel';
    const fullTitle = $derived(title ? `${title} - ${appName}` : appName);
</script>

<svelte:head>
    <title>{fullTitle}</title>
    {#if canonical}
        <link rel="canonical" href={canonical} />
    {/if}
    {#if noindex}
        <meta name="robots" content="noindex, nofollow" />
    {/if}
    {@render children?.()}
</svelte:head>
