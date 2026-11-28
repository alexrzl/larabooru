<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { t } from '@/stores/locale';

    /**
     * Теги в сайдбаре (согласовано 2026-11-27, доработка 2026-11-27 вечер):
     *
     * - клик по названию — отбор **только по этому тегу** (остальные сбрасываются);
     * - «+» — добавить тег к текущему набору;
     * - «−» — исключить тег из отбора (отрицательный `-tag`), повторный клик возвращает.
     *
     * Первый блок — теги постов текущей страницы (`sidebarTags`), второй —
     * «популярные за всё время» (`sidebarTagsGlobal`, включается настройкой).
     */
    type SidebarTag = {
        name: string;
        slug: string;
        count: number;
        category?: string;
        /** Ссылка «только этот тег» (сервер). */
        only_href?: string;
        /** Ссылка «добавить тег» (сервер). */
        include_href?: string;
        /** Ссылка «исключить тег» (сервер). */
        exclude_href?: string;
        /** Совместимость: переключение тега. */
        href?: string;
        /** Тег уже в отборе. */
        selected?: boolean;
        /** Тег исключён из отбора (`-tag`). */
        excluded?: boolean;
    };
    type Group = { category: string; label: string; tags: SidebarTag[] };

    type PageTags = { page: Group[] };
    type GlobalTags = { popular: SidebarTag[]; show_popular: boolean };

    const pageTags = $derived(
        (page.props.sidebarTags as PageTags | undefined) ?? { page: [] },
    );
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
    const hasPopular = $derived(
        globalTags.show_popular && globalTags.popular.length > 0,
    );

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

    const positives = (tags: string[]): string[] =>
        tags
            .filter((tag) => !tag.startsWith('-'))
            .map((tag) => tag.replace(/^\+/, ''));

    const negatives = (tags: string[]): string[] =>
        tags.filter((tag) => tag.startsWith('-')).map((tag) => tag.slice(1));

    // svelte-ignore state_referenced_locally
    let currentTags = $state<string[]>(
        splitTags((page.props.filters as { tags?: string } | undefined)?.tags),
    );

    $effect(() => {
        const next = splitTags(
            (page.props.filters as { tags?: string } | undefined)?.tags,
        );

        untrack(() => {
            currentTags = next;
        });
    });

    const selectedNow = $derived(positives(currentTags));
    const excludedNow = $derived(negatives(currentTags));

    /** Переход на `/posts` с новым набором тегов и сохранением остальных фильтров. */
    function apply(nextPositive: string[], nextNegative: string[]): void {
        const tags = [...nextPositive, ...nextNegative.map((tag) => `-${tag}`)];

        currentTags = tags;

        const filters = (page.props.filters ?? {}) as {
            rating?: string | null;
            sort?: string;
            period?: string | null;
        };

        const params: Record<string, string> = {};

        if (tags.length > 0) {
            params.tags = tags.join(' ');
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

        router.get('/posts', params, {
            preserveState: true,
            preserveScroll: true,
        });
    }

    /**
     * Клик по названию:
     * - тег не в отборе → отбор только по нему;
     * - тег уже выбран («+») или исключён («−») → убрать его из отбора.
     */
    function onlyTag(name: string): void {
        const inFilter =
            selectedNow.includes(name) || excludedNow.includes(name);

        if (inFilter) {
            apply(
                selectedNow.filter((tag) => tag !== name),
                excludedNow.filter((tag) => tag !== name),
            );

            return;
        }

        apply([name], []);
    }

    /** «+»: добавить тег к текущему набору. */
    function addTag(name: string): void {
        apply(
            [...selectedNow.filter((tag) => tag !== name), name],
            excludedNow.filter((tag) => tag !== name),
        );
    }

    /** «−»: исключить тег; если уже исключён — вернуть в набор. */
    function excludeTag(name: string): void {
        if (excludedNow.includes(name)) {
            apply(
                selectedNow,
                excludedNow.filter((tag) => tag !== name),
            );

            return;
        }

        apply(
            selectedNow.filter((tag) => tag !== name),
            [...excludedNow.filter((tag) => tag !== name), name],
        );
    }
</script>

{#snippet tagRow(tag: SidebarTag, category?: string)}
    {@const isSelected = selectedNow.includes(tag.name)}
    {@const isExcluded = excludedNow.includes(tag.name)}
    <div
        class="flex items-center gap-1 rounded px-1 py-0.5 text-sm {isSelected
            ? 'bg-accent text-foreground font-medium'
            : isExcluded
              ? 'bg-destructive/10 text-destructive'
              : 'hover:bg-accent'}"
        data-slot="sidebar-tag"
    >
        <button
            type="button"
            class="text-muted-foreground hover:text-foreground w-4 shrink-0 text-center leading-none"
            aria-label={$t('tags.add_to_filter', {
                name: tag.name.replace(/_/g, ' '),
            })}
            title={$t('tags.add_to_filter', {
                name: tag.name.replace(/_/g, ' '),
            })}
            data-test="sidebar-tag-add"
            onclick={() => addTag(tag.name)}
        >
            +
        </button>

        <button
            type="button"
            class="text-muted-foreground hover:text-destructive w-4 shrink-0 text-center leading-none"
            aria-label={$t('tags.exclude_from_filter', {
                name: tag.name.replace(/_/g, ' '),
            })}
            title={$t('tags.exclude_from_filter', {
                name: tag.name.replace(/_/g, ' '),
            })}
            data-test="sidebar-tag-exclude"
            onclick={() => excludeTag(tag.name)}
        >
            −
        </button>

        <button
            type="button"
            class="min-w-0 flex-1 truncate text-left {isExcluded
                ? 'line-through'
                : ''}"
            style={colorOf(category)
                ? `color: ${colorOf(category)}`
                : undefined}
            aria-current={isSelected ? 'true' : undefined}
            aria-label={isSelected || isExcluded
                ? $t('tags.remove_from_filter', {
                      name: tag.name.replace(/_/g, ' '),
                  })
                : $t('tags.only_this', { name: tag.name.replace(/_/g, ' ') })}
            data-test="sidebar-tag-name"
            onclick={() => onlyTag(tag.name)}
        >
            {#if isSelected}
                <span class="mr-1">✓</span>
            {/if}
            {tag.name.replace(/_/g, ' ')}
        </button>

        <span class="text-muted-foreground shrink-0 text-xs">{tag.count}</span>
    </div>
{/snippet}

{#if hasPageTags || hasPopular}
    <div class="grid gap-4 px-2 py-2" data-slot="sidebar-tags">
        {#if hasPageTags}
            <section class="grid gap-1">
                <h3
                    class="text-muted-foreground px-1 text-xs font-medium uppercase"
                >
                    {$t('home.tags_on_page')}
                </h3>

                {#each pageTags.page as group (group.category)}
                    <div class="grid gap-0.5">
                        <span
                            class="text-muted-foreground px-1 text-[11px] uppercase"
                        >
                            {group.label}
                        </span>

                        {#each group.tags as tag (tag.name)}
                            {@render tagRow(tag, group.category)}
                        {/each}
                    </div>
                {/each}
            </section>
        {/if}

        {#if hasPopular}
            <section class="grid gap-1" data-slot="sidebar-tags-popular">
                <h3
                    class="text-muted-foreground px-1 text-xs font-medium uppercase"
                >
                    {$t('home.popular_tags')}
                </h3>

                {#each globalTags.popular as tag (tag.name)}
                    {@render tagRow(tag, tag.category)}
                {/each}
            </section>
        {/if}
    </div>
{/if}
