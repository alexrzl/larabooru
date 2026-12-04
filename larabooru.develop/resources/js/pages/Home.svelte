<script lang="ts">
    import { Link, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import PostsCounter from '@/components/home/PostsCounter.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /**
     * Главная в режиме «счётчик» (`home_mode = counter`): картинный счётчик
     * изображений в постах, строка поиска и кнопка загрузки. Режим
     * переключается в админке.
     */
    let {
        counters,
        can,
        queue,
    }: {
        counters: {
            posts: number;
            tags: number;
            comments: number;
            users: number;
            /** `null` у не-стаффа: объём скрытого — служебная информация. */
            hidden: number | null;
        };
        /** Волна 12: очередь модерации для стаффа; `null` — у остальных. */
        queue: { pending: number; flagged: number; total: number } | null;
        can: { upload: boolean };
    } = $props();

    const page = usePage();
    let query = $state(
        (page.props.filters as { tags?: string } | undefined)?.tags ?? '',
    );
</script>

<AppHead title={$t('common.home')} />

<div class="mx-auto grid w-full max-w-3xl gap-6 py-6" data-page="home-counter">
    <header class="grid gap-1 text-center">
        <!-- Имя приложения — из shared props, а не литералом (V10). -->
        <h1 class="text-2xl font-semibold">{page.props.name ?? 'Larabooru'}</h1>
        <p class="text-muted-foreground text-sm">{$t('home.tagline')}</p>
    </header>

    {#if queue !== null && queue.total > 0}
        <section data-slot="home-queue-banner">
            <Link
                href="/admin/flagged"
                class="border-border bg-muted/40 hover:bg-muted flex min-h-11 items-center justify-between gap-3 rounded-md border px-4 text-sm transition-colors motion-reduce:transition-none"
                aria-label={$t('home.queue_banner_link', {
                    count: queue.total,
                })}
            >
                <span>{$t('home.queue_banner', { count: queue.total })}</span>
                <span aria-hidden="true" class="text-muted-foreground">›</span>
            </Link>
        </section>
    {/if}

    <form
        class="flex flex-wrap items-center gap-2"
        method="get"
        action="/posts"
    >
        <Input
            class="min-w-0 flex-1"
            name="tags"
            bind:value={query}
            placeholder={$t('home.search_placeholder')}
            aria-label={$t('common.search')}
            autocomplete="off"
        />
        <Button type="submit">{$t('common.search')}</Button>
        {#if can.upload}
            <Button variant="outline" asChild>
                {#snippet children(props)}
                    <Link href="/posts?modal=create" {...props}>
                        {$t('posts.upload')}
                    </Link>
                {/snippet}
            </Button>
        {/if}
    </form>

    <section
        class="grid justify-items-center gap-1"
        data-slot="home-posts-counter"
    >
        <PostsCounter value={counters.posts} />
        <p class="text-muted-foreground text-xs">
            {$t('home.counter_label')}
        </p>
    </section>

    <p class="text-muted-foreground text-center text-sm">
        <Link href="/posts" class="underline-offset-2 hover:underline">
            {$t('home.latest_posts')}
        </Link>
    </p>
</div>
