<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import { SidebarProvider } from '@/components/ui/sidebar';

    let { children }: { children?: Snippet } = $props();

    const isOpen = $derived(page.props.sidebarOpen);
</script>

<SidebarProvider defaultOpen={isOpen}>
    {@render children?.()}
</SidebarProvider>
