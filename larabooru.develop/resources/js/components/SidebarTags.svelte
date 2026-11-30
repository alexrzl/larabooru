<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import ChevronDown from '@lucide/svelte/icons/chevron-down';
    import {
        Accordion,
        AccordionContent,
        AccordionItem,
        AccordionTrigger,
    } from '@/components/ui/accordion';
    import { t } from '@/stores/locale';

    /**
     * Теги в сайдбаре (согласовано 2026-11-27, доработка 2026-11-27 вечер):
     *
     * - клик по названию — отбор **только по этому тегу** (остальные сбрасываются);
     * - «+» — добавить тег к текущему набору;
     * - «−» — исключить тег из отбора (отрицательный `-tag`), повторный клик возвращает.
     * - группы категорий — аккордеон (2026-11-29): по умолчанию открыты, свёрнутые
     *   запоминаются в localStorage; группа с тегом из отбора раскрывается сама
     *   и показывает бейдж с числом выбранных.
     *
     * Первый блок — теги постов текущей страницы (`sidebarTags`), второй —
     * «популярные за всё время» (`sidebarTagsGlobal`, включается настройкой).
     */
    type SidebarTag = {
        name: string;
        slug: string;
        count: number;
        category?: string;
        /** Тег уже в отборе (сервер отдаёт состояние, ссылки строит клиент). */
        selected?: boolean;
        /** Тег исключён из отбора (`-tag`). */
        excluded?: boolean;
    };
    type Group = { category: string; label: string; tags: SidebarTag[] };

    type PageTags = { page: Group[] };
    type GlobalTags = { popular: SidebarTag[]; show_popular: boolean };

    /** Свёрнутые группы — настройка устройства, как тема (не на сервере). */
    const CLOSED_GROUPS_KEY = 'sidebar_tags_closed_v1';

    function readClosedGroups(): string[] {
        try {
            const raw = localStorage.getItem(CLOSED_GROUPS_KEY);
            const parsed: unknown = raw === null ? [] : JSON.parse(raw);

            return Array.isArray(parsed)
                ? parsed.filter(
                      (value): value is string => typeof value === 'string',
                  )
                : [];
        } catch {
            return [];
        }
    }

    // svelte-ignore state_referenced_locally
    let closedGroups = $state<string[]>(readClosedGroups());

    const pageTags = $derived(
        (page.props.sidebarTags as PageTags | undefined) ?? { page: [] },
    );
    const globalTags = $derived(
        (page.props.sidebarTagsGlobal as GlobalTags | undefined) ?? {
            popular: [],
            show_popular: false,
        },
    );

    /** Цвет группы тега: точка-маркер через `--tag-color` (V8, как в TagPill). */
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

    /**
     * Отбор тегов: единственный источник истины — сервер (`props.filters.tags`).
     *
     * Раньше здесь лежал локальный `$state`, который синхронизировался эффектом.
     * Если отбор менялся в обход сайдбара (крестик «Очистить теги», «Сбросить всё»,
     * переход по ссылке, HMR), подсветка могла остаться от прошлого отбора.
     * Теперь состояние выводится из props, а `optimistic` живёт только до ответа
     * сервера и сбрасывается на любую смену страницы.
     */
    const serverTags = $derived(
        splitTags((page.props.filters as { tags?: string } | undefined)?.tags),
    );

    /** Оптимистичный отбор: обновляется сразу при клике по «+»/«−»/названию. */
    let optimistic = $state<string[] | null>(null);

    /** Отпечаток последнего ответа сервера: по нему сбрасываем оптимистичный отбор. */
    let lastServerSignature = '';

    $effect(() => {
        const signature = `${page.url}|${serverTags.join(' ')}`;

        if (signature === lastServerSignature) {
            return;
        }

        lastServerSignature = signature;

        untrack(() => {
            optimistic = null;
        });
    });

    const currentTags = $derived(optimistic ?? serverTags);

    const selectedNow = $derived(positives(currentTags));
    const excludedNow = $derived(negatives(currentTags));

    /** Категории, которые сейчас на странице (порядок сервера сохраняем). */
    const pageCategories = $derived(
        pageTags.page.map((group) => group.category),
    );

    /** Открытые группы = все категории страницы минус свёрнутые пользователем. */
    const openGroups = $derived(
        pageCategories.filter((category) => !closedGroups.includes(category)),
    );

    const selectedInGroup = (group: Group): number =>
        group.tags.filter((tag) => selectedNow.includes(tag.name)).length;

    function persistClosedGroups(): void {
        try {
            localStorage.setItem(
                CLOSED_GROUPS_KEY,
                JSON.stringify(closedGroups),
            );
        } catch {
            // Приватный режим/квота — состояние просто не запомнится.
        }
    }

    /** Пользователь свернул/развернул группу: запоминаем и сохраняем. */
    function handleOpenChange(next: string[]): void {
        closedGroups = pageCategories.filter(
            (category) => !next.includes(category),
        );
        persistClosedGroups();
    }

    /**
     * Авто-раскрытие: если в отборе появился тег из свёрнутой группы, группа
     * открывается (иначе выбранный тег «спрятан»). Срабатывает на смену отбора,
     * а не на каждый рендер — вручную свёрнутую группу это не «открывает обратно».
     */
    // Пустая подпись — чтобы первый проход эффекта сработал и раскрыл группы
    // с уже выбранными тегами (например, при заходе по ссылке `?tags=1girl`).
    let selectionSignature = '';

    $effect(() => {
        const signature = selectedNow.join('|');

        if (signature === selectionSignature) {
            return;
        }

        selectionSignature = signature;

        const forced = pageTags.page
            .filter((group) =>
                group.tags.some((tag) => selectedNow.includes(tag.name)),
            )
            .map((group) => group.category);

        if (forced.length === 0) {
            return;
        }

        const next = closedGroups.filter(
            (category) => !forced.includes(category),
        );

        if (next.length !== closedGroups.length) {
            closedGroups = next;
            persistClosedGroups();
        }
    });

    /** Переход на `/posts` с новым набором тегов и сохранением остальных фильтров. */
    function apply(nextPositive: string[], nextNegative: string[]): void {
        const tags = [...nextPositive, ...nextNegative.map((tag) => `-${tag}`)];

        // Оптимистично до ответа сервера: быстрые клики по «+»/«−» не теряются.
        optimistic = tags;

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
        style={colorOf(category)
            ? `--tag-color: ${colorOf(category)}`
            : undefined}
    >
        <button
            type="button"
            class="text-muted-foreground hover:text-foreground inline-flex size-6 shrink-0 items-center justify-center text-xs leading-none"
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
            class="text-muted-foreground hover:text-destructive inline-flex size-6 shrink-0 items-center justify-center text-xs leading-none"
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
            class="min-h-6 min-w-0 flex-1 truncate text-left {isExcluded
                ? 'line-through'
                : ''}"
            aria-current={isSelected ? 'true' : undefined}
            aria-label={isSelected || isExcluded
                ? $t('tags.remove_from_filter', {
                      name: tag.name.replace(/_/g, ' '),
                  })
                : $t('tags.only_this', { name: tag.name.replace(/_/g, ' ') })}
            data-test="sidebar-tag-name"
            onclick={() => onlyTag(tag.name)}
        >
            {#if colorOf(category)}
                <span
                    class="bg-(--tag-color) mr-1 inline-block size-2 rounded-full align-middle"
                    aria-hidden="true"
                ></span>
            {/if}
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

                <Accordion
                    value={openGroups}
                    onValueChange={handleOpenChange}
                    class="gap-0.5"
                >
                    {#each pageTags.page as group (group.category)}
                        <AccordionItem
                            value={group.category}
                            class="border-none"
                            data-test="sidebar-tag-group"
                        >
                            <AccordionTrigger
                                class="text-muted-foreground hover:text-foreground min-h-8 rounded px-1 py-1 text-[11px] uppercase"
                                data-test="sidebar-tag-group-toggle"
                            >
                                <span class="min-w-0 flex-1 truncate">
                                    {group.label}
                                </span>

                                {#if selectedInGroup(group) > 0}
                                    <span
                                        class="bg-primary text-primary-foreground ml-1 rounded-full px-1.5 text-[10px] leading-4"
                                        data-test="sidebar-tag-group-selected"
                                    >
                                        {selectedInGroup(group)}
                                    </span>
                                {/if}

                                <ChevronDown
                                    class="ml-1 size-3 shrink-0 transition-transform duration-150 group-data-[state=open]:rotate-180 motion-reduce:transition-none"
                                    aria-hidden="true"
                                />
                            </AccordionTrigger>

                            <AccordionContent class="grid gap-0.5 pt-0.5">
                                {#each group.tags as tag (tag.name)}
                                    {@render tagRow(tag, group.category)}
                                {/each}
                            </AccordionContent>
                        </AccordionItem>
                    {/each}
                </Accordion>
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
