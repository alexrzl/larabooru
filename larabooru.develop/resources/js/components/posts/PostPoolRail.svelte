<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import { t } from '@/stores/locale';
    import { cn } from '@/lib/utils';
    import type {
        RailKinship,
        RailPool,
        RailPoolChip,
        RailThumb,
    } from '@/types/post-rail';

    /**
     * Полоса пула и родственных постов над медиа (волна 9).
     *
     * ≥md — двухрядная полоса (пул + родственные), <md — свёрнутая строка 44 px
     * с раскрытием. Текущий пост помечен кольцом и `aria-current`, миниатюры —
     * ссылки с `?pool=`, чтобы не терять выбранный пул. Скрытие запоминается в
     * `lib/rail-hidden.ts`; вернуть полосу можно из меню поста (батч 9.3).
     */
    let {
        pool,
        pools = [],
        kinship = null,
        hidden = false,
        onhide,
        class: className = '',
    }: {
        pool: RailPool | null;
        pools?: RailPoolChip[];
        kinship?: RailKinship | null;
        hidden?: boolean;
        onhide?: () => void;
        class?: string;
    } = $props();

    /** Раскрыта ли полоса на мобильном. */
    let expanded = $state(false);
    let railEl = $state<HTMLElement | null>(null);

    // Текущая миниатюра должна быть в кадре даже в длинном пуле: центруем её
    // внутри ленты один раз после монтирования (берём видимый вариант — на
    // телефоне десктопный блок скрыт display:none).
    $effect(() => {
        if (railEl === null) {
            return;
        }

        const nodes = railEl.querySelectorAll<HTMLElement>(
            '[data-slot="rail-thumb-current"]',
        );

        for (const node of nodes) {
            if (node.offsetParent !== null) {
                node.scrollIntoView({ inline: 'center', block: 'nearest' });
                break;
            }
        }
    });

    const hasPool = $derived(pool !== null);
    const hasKinship = $derived(
        kinship !== null &&
            (kinship.parent !== null ||
                kinship.children.length > 0 ||
                kinship.siblings_count > 0),
    );
    const visible = $derived(!hidden && (hasPool || hasKinship));
    const currentPostUrl = $derived(
        pool?.posts.find((item) => item.is_current)?.url ?? null,
    );

    /** Три миниатюры вокруг текущего — для свёрнутой строки на телефоне. */
    const miniThumbs = $derived.by(() => {
        if (pool === null) {
            return [];
        }

        const index = pool.posts.findIndex((item) => item.is_current);
        const start = Math.max(0, index - 1);

        return pool.posts.slice(start, start + 3);
    });

    /** Ссылка на пост: серверный адрес (числовой/ULID) + контекст пула. */
    function postHref(item: RailThumb): string {
        return pool === null ? item.url : `${item.url}?pool=${pool.ulid}`;
    }

    function thumbLabel(item: RailThumb): string {
        return $t('posts.rail_thumb', { id: item.id, rating: item.rating });
    }

    function chipHref(ulid: string): string {
        // Адрес текущего поста — канонический (D-1): unlisted/private живут на ULID,
        // числовой адрес для них дал бы 404 при переключении пула.
        return currentPostUrl === null
            ? '/posts'
            : `${currentPostUrl}?pool=${ulid}`;
    }
</script>

{#snippet thumb(item: RailThumb, size: string)}
    {#if item.is_current}
        <span
            class={cn(
                'relative inline-flex shrink-0 overflow-hidden rounded-md border border-primary ring-2 ring-primary ring-offset-1 ring-offset-background',
                size,
            )}
            aria-current="page"
            aria-label={thumbLabel(item)}
            data-slot="rail-thumb-current"
        >
            {#if item.preview_url}
                <img
                    src={item.preview_url}
                    alt=""
                    class="size-full object-cover"
                    loading="eager"
                />
            {:else}
                <span
                    class="bg-muted text-muted-foreground grid size-full place-items-center text-[10px]"
                    aria-hidden="true"
                >
                    #{item.id}
                </span>
            {/if}
        </span>
    {:else}
        <Link
            href={postHref(item)}
            class={cn(
                'relative inline-flex shrink-0 overflow-hidden rounded-md border bg-muted/30 transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none',
                size,
            )}
            aria-label={thumbLabel(item)}
            data-slot="rail-thumb"
        >
            {#if item.preview_url}
                <img
                    src={item.preview_url}
                    alt=""
                    class="size-full object-cover"
                    loading="lazy"
                    decoding="async"
                />
            {:else}
                <span
                    class="bg-muted text-muted-foreground grid size-full place-items-center text-[10px]"
                    aria-hidden="true"
                >
                    #{item.id}
                </span>
            {/if}
        </Link>
    {/if}
{/snippet}

{#snippet kinThumb(
    item: RailThumb,
    size: string,
    caption: string,
    parent = false,
)}
    <!-- Подпись — отдельной строкой под миниатюрой: в 48 px оверлей 9 px
         не читался (замечание владельца 2026-12-02). -->
    <div class="flex flex-col items-center gap-1">
        {@render thumb(item, size)}
        <span
            class={cn(
                'text-[10px] leading-none whitespace-nowrap',
                parent ? 'text-primary font-medium' : 'text-muted-foreground',
            )}
            data-slot="rail-caption"
        >
            {caption}
        </span>
    </div>
{/snippet}

{#snippet hideButton()}
    <button
        type="button"
        class="text-muted-foreground inline-flex size-11 items-center justify-center rounded-md text-base hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:size-8"
        aria-label={$t('posts.rail_hide')}
        data-test="rail-hide"
        onclick={onhide}
    >
        ×
    </button>
{/snippet}

{#snippet chips()}
    {#if pools.length > 1}
        <nav
            class="flex flex-wrap items-center gap-1"
            aria-label={$t('posts.rail_chips_aria')}
            data-slot="rail-chips"
        >
            {#each pools as chip (chip.ulid)}
                {@const active = pool?.ulid === chip.ulid}
                <Link
                    href={chipHref(chip.ulid)}
                    class={cn(
                        'rounded-full border px-2 py-0.5 text-xs transition-colors hover:bg-muted motion-reduce:transition-none',
                        active
                            ? 'border-primary text-primary'
                            : 'text-muted-foreground',
                    )}
                    aria-current={active ? 'page' : undefined}
                >
                    {chip.name}
                </Link>
            {/each}
        </nav>
    {/if}
{/snippet}

{#snippet arrows()}
    {#if pool !== null}
        <div class="flex shrink-0 items-center gap-1">
            {#if pool.prev}
                <Link
                    href={`${pool.prev.url}?pool=${pool.ulid}`}
                    class="inline-flex size-11 items-center justify-center rounded-md border text-base hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:size-8"
                    aria-label={$t('posts.rail_prev')}
                >
                    ‹
                </Link>
            {:else}
                <span
                    class="text-muted-foreground/50 inline-flex size-11 items-center justify-center rounded-md border text-base md:size-8"
                    aria-hidden="true"
                >
                    ‹
                </span>
            {/if}

            {#if pool.next}
                <Link
                    href={`${pool.next.url}?pool=${pool.ulid}`}
                    class="inline-flex size-11 items-center justify-center rounded-md border text-base hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:size-8"
                    aria-label={$t('posts.rail_next')}
                >
                    ›
                </Link>
            {:else}
                <span
                    class="text-muted-foreground/50 inline-flex size-11 items-center justify-center rounded-md border text-base md:size-8"
                    aria-hidden="true"
                >
                    ›
                </span>
            {/if}
        </div>
    {/if}
{/snippet}

{#snippet poolStrip(size: string)}
    {#if pool !== null}
        <div
            class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto pb-1"
            data-slot="rail-pool-strip"
        >
            {#each pool.posts as item (item.id)}
                {@render thumb(item, size)}
            {/each}
        </div>
    {/if}
{/snippet}

{#snippet kinshipThumbs(size: string)}
    {#if kinship !== null}
        <div
            class="flex min-w-0 flex-1 flex-wrap items-start gap-2"
            aria-label={$t('posts.rail_related')}
        >
            {#if kinship.parent}
                {@render kinThumb(
                    kinship.parent,
                    size,
                    $t('posts.rail_parent_tag'),
                    true,
                )}
            {/if}
            {#each kinship.children as child (child.id)}
                {@render kinThumb(child, size, $t('posts.rail_child_tag'))}
            {/each}
        </div>
    {/if}
{/snippet}

{#if visible}
    <section
        bind:this={railEl}
        class={cn('flex flex-col gap-2', className)}
        data-slot="post-rail"
        aria-label={$t('posts.rail_pool_aria')}
    >
        <!-- Чипы пулов: на десктопе всегда, на телефоне — внутри раскрытой полосы,
             чтобы свёрнутая строка оставалась 44 px. -->
        <div class="hidden md:block">
            {@render chips()}
        </div>

        <!-- Десктоп: два ряда, всегда развёрнуты (docs/design/pools/variant-a.png). -->
        <div class="hidden flex-col gap-2 md:flex">
            {#if pool !== null}
                <div
                    class="bg-card flex items-start gap-3 rounded-lg border p-2"
                >
                    <div class="w-44 shrink-0">
                        <div
                            class="text-muted-foreground text-[11px] tracking-wide uppercase"
                        >
                            {$t('posts.rail_pool')}
                        </div>
                        <Link
                            href={`/pools/${pool.ulid}`}
                            class="block truncate font-semibold hover:underline"
                        >
                            {pool.name}
                        </Link>
                        <div class="text-muted-foreground text-xs">
                            {$t('posts.rail_position', {
                                current: pool.position,
                                total: pool.total,
                            })}
                        </div>
                    </div>

                    {@render poolStrip('size-16')}

                    <div class="flex shrink-0 items-center gap-1">
                        {@render arrows()}
                        <Link
                            href={`/pools/${pool.ulid}`}
                            class="text-primary px-2 text-xs hover:underline"
                        >
                            {$t('posts.rail_open_pool')}
                        </Link>
                        {@render hideButton()}
                    </div>
                </div>
            {/if}

            {#if hasKinship && kinship !== null}
                <div
                    class="bg-card flex items-start gap-3 rounded-lg border p-2"
                >
                    <div class="w-44 shrink-0">
                        <div
                            class="text-muted-foreground text-[11px] tracking-wide uppercase"
                        >
                            {$t('posts.rail_related')}
                        </div>
                        {#if kinship.parent}
                            <Link
                                href={kinship.parent.url}
                                class="block truncate font-semibold hover:underline"
                            >
                                {$t('posts.rail_parent')}
                            </Link>
                        {:else}
                            <div class="truncate font-semibold">
                                {$t('posts.rail_children', {
                                    count: kinship.children_total,
                                })}
                            </div>
                        {/if}
                        {#if kinship.siblings_count > 0}
                            <div class="text-muted-foreground text-xs">
                                {$t('posts.rail_siblings', {
                                    count: kinship.siblings_count,
                                })}
                            </div>
                        {/if}
                    </div>

                    {@render kinshipThumbs('size-12')}

                    <div class="flex shrink-0 items-center gap-2">
                        {#if kinship.parent && kinship.siblings_count > 0}
                            <Link
                                href={kinship.parent.url}
                                class="text-primary text-xs hover:underline"
                            >
                                {$t('posts.rail_all_variants')}
                            </Link>
                        {/if}
                        {@render hideButton()}
                    </div>
                </div>
            {/if}
        </div>

        <!-- Мобильный: свёрнутая строка 44 px + раскрытие (docs/design/pools/mobile.png). -->
        <div class="flex flex-col gap-1 md:hidden">
            <div
                class="bg-card flex items-center gap-1.5 rounded-lg border px-2 py-1.5"
            >
                {#if pool !== null}
                    <span
                        class="bg-primary size-2 shrink-0 rounded-full"
                        aria-hidden="true"
                    ></span>
                    <span class="text-muted-foreground text-[11px]">
                        {$t('posts.rail_pool')}
                    </span>
                    <span class="max-w-28 truncate text-xs font-semibold">
                        {pool.name}
                    </span>
                    <span class="text-muted-foreground text-[11px]">
                        {pool.position}/{pool.total}
                    </span>
                    <div class="ml-0.5 flex gap-1" aria-hidden="true">
                        {#each miniThumbs as item (item.id)}
                            <span
                                class={cn(
                                    'inline-flex size-5 overflow-hidden rounded',
                                    item.is_current
                                        ? 'ring-2 ring-primary'
                                        : 'border',
                                )}
                            >
                                {#if item.preview_url}
                                    <img
                                        src={item.preview_url}
                                        alt=""
                                        class="size-full object-cover"
                                        loading="eager"
                                    />
                                {/if}
                            </span>
                        {/each}
                    </div>
                {/if}

                <button
                    type="button"
                    class="border-muted-foreground/40 ml-auto inline-flex size-11 items-center justify-center rounded-md border text-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    aria-expanded={expanded}
                    aria-controls="post-rail-mobile"
                    aria-label={$t('posts.rail_expand')}
                    onclick={() => (expanded = !expanded)}
                >
                    {expanded ? '▴' : '▾'}
                </button>
                {@render hideButton()}
            </div>

            {#if hasKinship && kinship !== null}
                <div
                    class="text-muted-foreground flex flex-wrap items-center gap-1 px-1 text-[11px]"
                >
                    {#if kinship.parent}
                        <!-- Все три чипа — действия (решение владельца 2026-12-03):
                             родитель → его страница, «Дочерних» → раскрыть ленту,
                             «Ещё вариантов» → родитель, где видны все варианты. -->
                        <Link
                            href={kinship.parent.url}
                            class="inline-flex min-h-11 items-center rounded-full border px-2.5 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label={$t('posts.rail_parent_open', {
                                id: kinship.parent.id,
                            })}
                        >
                            {$t('posts.rail_parent')} #{kinship.parent.id}
                        </Link>
                    {/if}
                    {#if kinship.children_total > 0}
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center rounded-full border px-2.5 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-expanded={expanded}
                            aria-controls="post-rail-mobile"
                            aria-label={$t('posts.rail_children_open', {
                                count: kinship.children_total,
                            })}
                            onclick={() => (expanded = !expanded)}
                        >
                            {$t('posts.rail_children', {
                                count: kinship.children_total,
                            })}
                        </button>
                    {/if}
                    {#if kinship.siblings_count > 0 && kinship.parent}
                        <Link
                            href={kinship.parent.url}
                            class="inline-flex min-h-11 items-center rounded-full border px-2.5 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label={$t('posts.rail_siblings_open', {
                                count: kinship.siblings_count,
                            })}
                        >
                            {$t('posts.rail_siblings', {
                                count: kinship.siblings_count,
                            })}
                        </Link>
                    {/if}
                </div>
            {/if}

            {#if expanded}
                <div
                    id="post-rail-mobile"
                    class="bg-card flex flex-col gap-2 rounded-lg border p-2"
                >
                    {@render chips()}

                    {#if pool !== null}
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="text-muted-foreground text-[11px] tracking-wide uppercase"
                            >
                                {$t('posts.rail_pool')} · {pool.name} · {pool.position}/{pool.total}
                            </span>
                            {@render arrows()}
                        </div>
                        {@render poolStrip('size-11')}
                        <Link
                            href={`/pools/${pool.ulid}`}
                            class="text-primary text-xs hover:underline"
                        >
                            {$t('posts.rail_open_pool')}
                        </Link>
                    {/if}

                    {#if hasKinship && kinship !== null}
                        {@render kinshipThumbs('size-11')}
                        {#if kinship.parent && kinship.siblings_count > 0}
                            <Link
                                href={kinship.parent.url}
                                class="text-primary text-xs hover:underline"
                            >
                                {$t('posts.rail_all_variants')}
                            </Link>
                        {/if}
                    {/if}
                </div>
            {/if}
        </div>
    </section>
{/if}
