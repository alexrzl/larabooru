<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import AppLayout from '@/layouts/app/AppSidebarLayout.svelte';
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
</script>

<AppLayout {breadcrumbs}>
    {@render children?.()}

    <footer
        class="border-t border-sidebar-border/70 px-4 py-3 text-center text-xs text-muted-foreground"
    >
        © {year} {appName}
    </footer>
</AppLayout>
