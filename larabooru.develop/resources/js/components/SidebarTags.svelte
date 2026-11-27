<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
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
    type SidebarTag = {
        name: string;
        slug: string;
        count: number;
        category?: string;
        /** Ссылка «добавить/убрать тег» — собирается на сервере. */
        href?: string;
        /** Тег уже в текущем отборе. */
        selected?: boolean;
    };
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

    /** Цвет группы тега: им красим текст тега (согласовано 2026-11-27). */
    const tagColors = $derived(
        (page.props.tagColors as Record<string, string> | undefined) ?? {},
    );

    const colorOf = (category?: string): string | undefined =>
        category ? tagColors[category] : undefined;

    const hasPageTags = $derived(pageTags.page.length > 0);
    const hasPopular = $derived(globalTags.show_popular && globalTags.popular.length > 0);

    /**
     * Локальный отбор: обновляется сразу при клике и синхронизируется с сервером
     * после навигации. Нужен потому, что `href` из разметки устаревает, пока
     * Inertia не получил ответ: при быстрых кликах терялся предыдущий тег.
     */
    const splitTags = (value: unknown): string[] =>
        String(value ?? '')
            .split(/\s+/)
            .map((tag) => tag.trim())
            .filter((tag) => tag !== '');

    // svelte-ignore state_referenced_locally
    let selectedNow = $state<string[]>(
        splitTags((page.props.filters as { tags?: string } | undefined)?.tags),
    );

    $effect(() => {
        const next = splitTags((page.props.filters as { tags?: string } | undefined)?.tags);

        untrack(() => {
            selectedNow = next;
        });
    });

    /** Клик по тегу: добавить/убрать отбор и перейти на `/posts` с остальными фильтрами. */
    function toggleTag(name: string): void {

        const current = selectedNow;
        const next = current.includes(name)
            ? current.filter((tag) => tag !== name)
            : [...current, name];

        selectedNow = next;

        const filters = (page.props.filters ?? {}) as {
            rating?: string | null;
            sort?: string;
            period?: string | null;
        };

        const params: Record<string, string> = {};

        if (next.length > 0) {
            params.tags = next.join(' ');
        }

        if (filters.rating) {
            params.rating = filters.rating;
        }

        if (filters.sort && filters.sort !== 'newest') {
            params.sort = filters.sort;
        }

        if (filters.period) {
            params.period = filters.period;
        }

        router.get('/posts', params, { preserveState: true, preserveScroll: true });
    }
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
                            {@const isSelected = selectedNow.includes(tag.name)}
                            <a
                                href={tag.href ?? '/posts'}
                                onclick={(event: MouseEvent) => {
                                    event.preventDefault();
                                    toggleTag(tag.name);
                                }}
                                class="flex items-center justify-between gap-2 rounded px-1 py-0.5 text-sm {isSelected
                                    ? 'bg-accent text-foreground font-medium'
                                    : 'hover:bg-accent'}"
                                aria-current={isSelected ? 'true' : undefined}
                                data-test="sidebar-tag"
                            >
                                <span
                                    class="truncate"
                                    style={colorOf(group.category)
                                        ? `color: ${colorOf(group.category)}`
                                        : undefined}
                                >
                                    {#if isSelected}
                                        <span class="mr-1">✓</span>
                                    {/if}
                                    {tag.name.replace(/_/g, ' ')}
                                </span>
                                <span class="text-muted-foreground text-xs">{tag.count}</span>
                            </a>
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
                    {@const isSelected = selectedNow.includes(tag.name)}
                    <a
                        href={tag.href ?? '/posts'}
                        onclick={(event: MouseEvent) => {
                            event.preventDefault();
                            toggleTag(tag.name);
                        }}
                        class="flex items-center justify-between gap-2 rounded px-1 py-0.5 text-sm {isSelected
                            ? 'bg-accent text-foreground font-medium'
                            : 'hover:bg-accent'}"
                        aria-current={isSelected ? 'true' : undefined}
                        data-test="sidebar-tag"
                    >
                        <span
                            class="truncate"
                            style={colorOf(tag.category)
                                ? `color: ${colorOf(tag.category)}`
                                : undefined}
                        >
                            {#if isSelected}
                                <span class="mr-1">✓</span>
                            {/if}
                            {tag.name.replace(/_/g, ' ')}
                        </span>
                        <span class="text-muted-foreground text-xs">{tag.count}</span>
                    </a>
                {/each}
            </section>
        {/if}
    </div>
{/if}
