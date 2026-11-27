<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import { t } from '@/stores/locale';

    /**
     * Теги в сайдбаре (согласовано 2026-11-27).
     *
     * Первый блок — теги постов текущей страницы (props `sidebarTags`,
     * приходят только со страниц постов), сгруппированные по категориям
     * copyright → character → artist → general → meta и отсортированные
     * по частоте. Второй блок «популярные за всё время» — общий для всех
     * страниц (`sidebarTagsGlobal`), включается в админке.
     */
    type SidebarTag = { name: string; slug: string; count: number };
    type Group = { category: string; label: string; tags: SidebarTag[] };

    type PageTags = { page: Group[] };
    type GlobalTags = { popular: SidebarTag[]; show_popular: boolean };

    const pageTags = $derived((page.props.sidebarTags as PageTags | undefined) ?? { page: [] });
    const globalTags = $derived(
        (page.props.sidebarTagsGlobal as GlobalTags | undefined) ?? {
            popular: [],
            show_popular: false,
        },
    );

    const hasPageTags = $derived(pageTags.page.length > 0);
    const hasPopular = $derived(globalTags.show_popular && globalTags.popular.length > 0);
</script>

{#if hasPageTags || hasPopular}
    <div class="grid gap-4 px-2 py-2" data-slot="sidebar-tags">
        {#if hasPageTags}
            <section class="grid gap-1">
                <h3 class="text-muted-foreground px-1 text-xs font-medium uppercase">
                    {$t('home.tags_on_page')}
                </h3>

                {#each pageTags.page as group (group.category)}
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

        {#if hasPopular}
            <section class="grid gap-1" data-slot="sidebar-tags-popular">
                <h3 class="text-muted-foreground px-1 text-xs font-medium uppercase">
                    {$t('home.popular_tags')}
                </h3>

                {#each globalTags.popular as tag (tag.name)}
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
