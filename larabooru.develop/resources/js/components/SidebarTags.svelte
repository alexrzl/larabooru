<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import { t } from '@/stores/locale';

    /**
     * Теги в сайдбаре (согласовано 2026-11-27).
     *
     * Первый блок — теги постов текущей страницы, сгруппированные по категориям
     * (copyright → character → artist → general → meta) и отсортированные по
     * частоте. Второй блок «популярные за всё время» включается в админке.
     * Данные приходят props `sidebarTags` только со страниц постов.
     */
    type SidebarTag = { name: string; slug: string; count: number };
    type Group = { category: string; label: string; tags: SidebarTag[] };

    type SidebarTags = {
        page: Group[];
        popular: SidebarTag[];
        show_popular: boolean;
    };

    const data = $derived(
        (page.props.sidebarTags as SidebarTags | undefined) ?? null,
    );
</script>

{#if data && (data.page.length > 0 || (data.show_popular && data.popular.length > 0))}
    <div class="grid gap-4 px-2 py-2" data-slot="sidebar-tags">
        {#if data.page.length > 0}
            <section class="grid gap-1">
                <h3 class="text-muted-foreground px-1 text-xs font-medium uppercase">
                    {$t('home.tags_on_page')}
                </h3>

                {#each data.page as group (group.category)}
                    <div class="grid gap-0.5">
                        <span class="text-muted-foreground px-1 text-[11px] uppercase">
                            {group.label}
                        </span>

                        {#each group.tags as tag (tag.name)}
                            <Link
                                href={`/posts?tags=${encodeURIComponent(tag.name)}`}
                                class="hover:bg-accent flex items-center justify-between gap-2 rounded px-1 py-0.5 text-sm"
                            >
                                <span class="truncate">{tag.name.replace(/_/g, ' ')}</span>
                                <span class="text-muted-foreground text-xs">{tag.count}</span>
                            </Link>
                        {/each}
                    </div>
                {/each}
            </section>
        {/if}

        {#if data.show_popular && data.popular.length > 0}
            <section class="grid gap-1" data-slot="sidebar-tags-popular">
                <h3 class="text-muted-foreground px-1 text-xs font-medium uppercase">
                    {$t('home.popular_tags')}
                </h3>

                {#each data.popular as tag (tag.name)}
                    <Link
                        href={`/posts?tags=${encodeURIComponent(tag.name)}`}
                        class="hover:bg-accent flex items-center justify-between gap-2 rounded px-1 py-0.5 text-sm"
                    >
                        <span class="truncate">{tag.name.replace(/_/g, ' ')}</span>
                        <span class="text-muted-foreground text-xs">{tag.count}</span>
                    </Link>
                {/each}
            </section>
        {/if}
    </div>
{/if}
