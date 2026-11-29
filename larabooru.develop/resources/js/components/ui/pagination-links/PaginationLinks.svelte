<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';

    type PageLink = {
        url: string | null;
        label: string;
        active: boolean;
    };

    let {
        links,
        class: className = '',
    }: {
        /** `links` из props (docs/props-contract.md 10.3). */
        links: PageLink[];
        class?: string;
    } = $props();
</script>

{#if links.length > 3}
    <nav
        data-slot="pagination-links"
        aria-label={$t('common.pagination_label')}
        class={cn('flex flex-wrap items-center justify-center gap-1', className)}
    >
        {#each links as link, index (index)}
            {#if link.url === null}
                <span class="text-muted-foreground px-2 py-1 text-sm">
                    <!-- Н11: метки уже декодированы на сервере (PaginationProps),
                         поэтому рендерим текстом — без {@html}. -->
                    {link.label}
                </span>
            {:else}
                <!-- Inertia-переход без прыжка наверх (F10). -->
                <Link
                    href={link.url}
                    preserveScroll
                    aria-current={link.active ? 'page' : undefined}
                    class={cn(
                        'hover:bg-accent rounded-md border px-2 py-1 text-sm',
                        link.active && 'border-primary bg-accent/60 font-medium',
                    )}
                >
                    {link.label}
                </Link>
            {/if}
        {/each}
    </nav>
{/if}
