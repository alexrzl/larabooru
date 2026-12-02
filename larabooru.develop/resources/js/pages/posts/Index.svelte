<script lang="ts">
    import { Form, Link, router, usePage } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { PostGrid } from '@/components/posts';
    import PostUploadModal from '@/components/posts/PostUploadModal.svelte';
    import { TagInput, TagPill } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { openModal, readModal } from '@/lib/modals';
    import { useAuth } from '@/composables/useAuth';
    import { t } from '@/stores/locale';
    import type { PostCardData } from '@/types/post';
    import type { TagSuggestion } from '@/types/tag';

    /** Props — docs/props-contract.md, `Posts/Index` (10.3). */
    interface Props {
        posts: {
            data: PostCardData[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        filters: {
            tags: string;
            rating: string | null;
            sort: 'newest' | 'score' | 'favorites';
            period?: 'week' | 'month' | null;
        };
        relatedTags: TagSuggestion[];
        can: {
            create_post: boolean;
        };
        limits: { image: string; video: string };
        extensions: { image: string[]; video: string[] };
    }

    let { posts, filters, relatedTags, can, limits, extensions }: Props =
        $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));
    const { isAuthenticated } = useAuth();

    // Фильтры — локальное состояние, инициализируется из props (`untrack`: берём именно начальные значения).
    let tags = $state(untrack(() => filters.tags));

    /** Запоминаем выбранный быстрый фильтр в cookie `posts_quick` (год). */
    function rememberQuick(period: 'week' | 'month' | null): void {
        document.cookie = `posts_quick=${period ?? 'fresh'}; Path=/; Max-Age=31536000; SameSite=Lax`;
    }

    /** Запоминаем фильтр рейтинга в cookie `posts_rating` (год, 2026-12-02). */
    function rememberRating(value: string | null): void {
        document.cookie = `posts_rating=${value ?? 'any'}; Path=/; Max-Age=31536000; SameSite=Lax`;
    }

    /**
     * Сброс отборов: теги, рейтинг, сортировка и быстрый фильтр.
     *
     * Возвращает на чистый `/posts` без query — иначе сервер снова применит
     * сохранённый `posts_quick` и «очистка» не сработает.
     */
    /**
     * Применяет отбор тегов, сохраняя рейтинг, сортировку и быстрый фильтр.
     *
     * Один путь для «Очистить теги» и для снятия чипа (решение владельца
     * 2026-12-01): удаление чипа применяет отбор сразу, а не только по кнопке
     * «Применить». Добавление тега по-прежнему идёт через форму (V12.3).
     */
    function applyTags(nextTags: string): void {
        const params: Record<string, string> = {};

        if (nextTags !== '') {
            params.tags = nextTags;
        }

        if (rating !== 'any') {
            params.rating = rating;
        } else {
            // «Любой» — явный сброс (как скрытое поле формы): иначе сервер
            // подхватит сохранённый cookie, и отбор вернётся после снятия чипа.
            rememberRating(null);
        }

        if (sort !== 'newest') {
            params.sort = sort;
        }

        if (filters.period) {
            params.period = filters.period;
        }

        router.get('/posts', params, { preserveScroll: true });
    }

    /**
     * «Очистить теги»: убирает только теги, сохраняя рейтинг, сортировку
     * и быстрый фильтр (period). Клик сразу применяет отбор.
     */
    function clearTags(): void {
        tags = '';
        applyTags('');
    }

    function resetFilters(): void {
        tags = '';
        rating = 'any';
        sort = 'newest';
        rememberQuick(null);
        rememberRating(null);
        router.get('/posts', {}, { preserveScroll: true });
    }

    // Запоминаем URL списка, чтобы кнопка «Назад» на посте вела сразу к нему.
    // `page.url` читается внутри эффекта: иначе он выполнится один раз и после
    // смены фильтров в `sessionStorage` останется старый отбор (F12).
    $effect(() => {
        const currentUrl = page.url;

        try {
            sessionStorage.setItem('posts:return', currentUrl);
        } catch {
            // приватный режим — не критично
        }
    });

    /** Быстрый фильтр: «свежее» без периода, «лучшее» — по score с периодом. */

    /**
     * Ссылка на пост с текущим поиском: страница поста показывает «Поиск: …»
     * и листает соседние посты в рамках этого отбора (2026-11-27).
     */
    function postHref(card: PostCardData): string {
        const params = new URLSearchParams();

        if (filters.tags !== '') {
            params.set('tags', filters.tags);
        }

        if (filters.rating) {
            params.set('rating', filters.rating);
        }

        if (filters.sort !== 'newest') {
            params.set('sort', filters.sort);
        }

        if (filters.period) {
            params.set('period', filters.period);
        }

        const query = params.toString();

        return query === ''
            ? `/posts/${card.id}`
            : `/posts/${card.id}?${query}`;
    }
    const quickHref = (period: 'week' | 'month' | null): string => {
        const params = new URLSearchParams();

        if (filters.tags !== '') {
            params.set('tags', filters.tags);
        }

        if (filters.rating) {
            params.set('rating', filters.rating);
        }

        if (period === null) {
            params.set('sort', 'newest');
        } else {
            params.set('sort', 'score');
            params.set('period', period);
        }

        const query = params.toString();

        return query === '' ? '/posts' : `/posts?${query}`;
    };

    let rating = $state(untrack(() => filters.rating ?? 'any'));
    let sort = $state(untrack(() => filters.sort));

    /**
     * Рейтинг запоминается в cookie так же, как быстрый фильтр (2026-12-02).
     *
     * Пишем из эффекта, а не из обработчика формы: props после ответа сервера —
     * единственный источник истины, поэтому покрыты и «Применить», и снятие
     * тегов, и прямой заход по ссылке с `?rating=`. «Любой» сохраняется как
     * `any` и снимает отбор.
     *
     * Только для авторизованного: гостю сервер cookie не читает (он видит лишь
     * `safe`), а чужая подсказка всплыла бы после входа на другом аккаунте.
     */
    $effect(() => {
        if (isAuthenticated()) {
            rememberRating(filters.rating);
        }
    });

    /**
     * Один путь применения отбора (V12.3): все поля — в GET-форме ниже,
     * отправка по кнопке «Применить». Раньше рядом жил `$effect` с debounce,
     * который сам делал `router.get` при вводе тегов (и при этом молча
     * применял ещё не отправленные `rating`/`sort`) — пользователь не понимал,
     * когда отбор сработает, а кнопка выглядела лишней.
     */

    // Поля фильтра живут в локальном состоянии (TagInput/Select), поэтому при
    // навигации по ссылкам сайдбара их нужно подтягивать из props — иначе чипы
    // показывают старый отбор и кажется, что теги «не добавляются».
    $effect(() => {
        const nextTags = filters.tags;
        const nextRating = filters.rating ?? 'any';
        const nextSort = filters.sort;

        untrack(() => {
            tags = nextTags;
            rating = nextRating;
            sort = nextSort;
        });
    });
</script>

<AppHead title={$t('common.posts')} />

<div class="flex flex-col gap-4" data-page="posts-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-lg font-semibold">
                {$t('common.posts')}
                <span class="text-muted-foreground text-sm font-normal">
                    {posts.meta.total}
                </span>
            </h1>

            {#if can.create_post}
                <Button type="button" onclick={() => openModal('create')}>
                    {$t('posts.upload_title')}
                </Button>
            {/if}
        </div>
        <!-- Быстрые фильтры: свежее / лучшее за неделю / за месяц (2026-11-27).
             Inertia-переходы (`Link`) вместо полной перезагрузки (F10). -->
        <div class="flex flex-wrap gap-2" data-slot="posts-quick-filters">
            <Button
                variant={filters.period === null ? 'default' : 'outline'}
                size="sm"
                asChild
            >
                {#snippet children(props)}
                    <Link
                        href={quickHref(null)}
                        {...props}
                        onclick={() => rememberQuick(null)}
                    >
                        {$t('posts.fresh')}
                    </Link>
                {/snippet}
            </Button>
            <Button
                variant={filters.period === 'week' ? 'default' : 'outline'}
                size="sm"
                asChild
            >
                {#snippet children(props)}
                    <Link
                        href={quickHref('week')}
                        {...props}
                        onclick={() => rememberQuick('week')}
                    >
                        {$t('posts.best_week')}
                    </Link>
                {/snippet}
            </Button>
            <Button
                variant={filters.period === 'month' ? 'default' : 'outline'}
                size="sm"
                asChild
            >
                {#snippet children(props)}
                    <Link
                        href={quickHref('month')}
                        {...props}
                        onclick={() => rememberQuick('month')}
                    >
                        {$t('posts.best_month')}
                    </Link>
                {/snippet}
            </Button>
        </div>
    </header>

    <!-- Фильтры — GET-форма: значения попадают в query-строку (props `filters`). -->
    <Form
        method="get"
        action="/posts"
        class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end"
    >
        <div class="grid min-w-0 gap-1">
            <label class="text-xs" for="filter-tags">{$t('common.tags')}</label>
            <TagInput
                id="filter-tags"
                name="tags"
                bind:value={tags}
                placeholder={$t('posts.tags_placeholder')}
                onclear={clearTags}
                onremove={applyTags}
            />
        </div>

        <div class="grid min-w-0 gap-1">
            <label class="text-xs" for="filter-rating">
                {$t('posts.rating')}
            </label>
            <Select bind:value={rating}>
                <SelectTrigger id="filter-rating" class="w-full">
                    {rating === 'any' ? $t('common.any') : rating}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="any">{$t('common.any')}</SelectItem>
                    <SelectItem value="safe">safe</SelectItem>
                    <SelectItem value="questionable">questionable</SelectItem>
                    <SelectItem value="explicit">explicit</SelectItem>
                </SelectContent>
            </Select>
            <!-- GET-фильтры отправляются формой: значение Select дублируем скрытым полем. -->
            <input
                type="hidden"
                name="rating"
                value={rating === 'any' ? '' : rating}
            />
        </div>

        <div class="grid min-w-0 gap-1">
            <label class="text-xs" for="filter-sort">{$t('common.sort')}</label>
            <Select bind:value={sort}>
                <SelectTrigger id="filter-sort" class="w-full">
                    {sort === 'newest'
                        ? $t('posts.sort_newest')
                        : sort === 'score'
                          ? $t('posts.sort_score')
                          : $t('posts.sort_favorites')}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="newest">
                        {$t('posts.sort_newest')}
                    </SelectItem>
                    <SelectItem value="score">
                        {$t('posts.sort_score')}
                    </SelectItem>
                    <SelectItem value="favorites">
                        {$t('posts.sort_favorites')}
                    </SelectItem>
                </SelectContent>
            </Select>
            <input type="hidden" name="sort" value={sort} />
        </div>

        <!-- F11: без `period` серверный фолбэк из cookie не срабатывает (там
             условие «нет sort»), и «Применить» на «Лучшем за неделю» сбрасывал
             период. Передаём активный быстрый фильтр вместе остальным отбором. -->
        <input type="hidden" name="period" value={filters.period ?? ''} />

        <div class="flex flex-wrap items-end gap-2">
            <Button type="submit">{$t('common.apply')}</Button>
            <Button
                type="button"
                variant="outline"
                data-test="filters-reset"
                onclick={resetFilters}
            >
                {$t('common.reset_all')}
            </Button>
        </div>
    </Form>

    {#if relatedTags.length > 0}
        <div class="flex flex-wrap items-center gap-1" data-slot="related-tags">
            <span class="text-muted-foreground text-xs">
                {$t('posts.related_tags')}:
            </span>
            {#each relatedTags as tag (tag.id)}
                <TagPill
                    name={tag.name}
                    category={tag.category}
                    postCount={tag.post_count}
                    href={`/posts?tags=${tag.name}`}
                />
            {/each}
        </div>
    {/if}

    <PostGrid
        posts={posts.data}
        href={postHref}
        emptyTitle={$t('common.posts_empty')}
        emptyDescription={$t('common.posts_empty_hint')}
    />

    <PaginationLinks links={posts.links} />
</div>

{#if modal.name === 'create'}
    <PostUploadModal {limits} {extensions} />
{/if}
