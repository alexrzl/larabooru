<script lang="ts">
    import { Link, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /**
     * Главная в режиме «счётчик» (`home_mode = counter`): цифры постов/тегов,
     * строка поиска и кнопка загрузки. Режим переключается в админке.
     */
    let {
        counters,
        can,
    }: {
        counters: {
            posts: number;
            tags: number;
            comments: number;
            users: number;
            hidden: number;
        };
        can: { upload: boolean };
    } = $props();

    const page = usePage();
    let query = $state(
        (page.props.filters as { tags?: string } | undefined)?.tags ?? '',
    );

    const rows = $derived([
        {
            key: 'posts',
            label: $t('common.posts'),
            value: counters.posts,
            href: '/posts',
        },
        {
            key: 'tags',
            label: $t('common.tags'),
            value: counters.tags,
            href: '/tags',
        },
        {
            key: 'comments',
            label: $t('common.comments'),
            value: counters.comments,
            href: null,
        },
        {
            key: 'users',
            label: $t('common.users'),
            value: counters.users,
            href: '/admin/users',
        },
        {
            key: 'hidden',
            label: $t('home.hidden_posts'),
            value: counters.hidden,
            href: '/posts?status=pending',
        },
    ]);
</script>

<AppHead title={$t('common.dashboard')} />

<div class="mx-auto grid w-full max-w-3xl gap-6 py-6" data-page="home-counter">
    <header class="grid gap-1 text-center">
        <h1 class="text-2xl font-semibold">Larabooru</h1>
        <p class="text-muted-foreground text-sm">{$t('home.tagline')}</p>
    </header>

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

    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-5" data-slot="home-counters">
        {#each rows as row (row.key)}
            <div class="rounded-lg border p-3 text-center">
                <dt class="text-muted-foreground text-xs">{row.label}</dt>
                <dd class="text-xl font-semibold">
                    {#if row.href}
                        <Link href={row.href} class="hover:underline">
                            {row.value}
                        </Link>
                    {:else}
                        {row.value}
                    {/if}
                </dd>
            </div>
        {/each}
    </dl>

    <p class="text-muted-foreground text-center text-sm">
        <Link href="/posts" class="underline-offset-2 hover:underline">
            {$t('home.latest_posts')}
        </Link>
    </p>
</div>
