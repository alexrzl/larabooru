<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';

    type Point = {
        date: string;
        posts: number;
        views: number;
        comments: number;
        users: number;
        searches: number;
    };

    type TopTag = { name: string; category: string; post_count: number };
    type TopPost = {
        ulid: string;
        score: number;
        rating: string;
        preview: string | null;
        created_at: string | null;
    };

    /** Props — `Admin/Analytics/Dashboard` (docs/props-contract.md; Dev-Фаза 8.3). */
    interface Props {
        period: { days: number; from: string; to: string };
        series: Point[];
        totals: {
            posts: number;
            users: number;
            comments: number;
            tags: number;
            period_posts: number;
            period_views: number;
            period_comments: number;
            period_users: number;
            period_searches: number;
        };
        topTags: TopTag[];
        topPosts: TopPost[];
    }

    let { period, series, totals, topTags, topPosts }: Props = $props();

    const ranges = [1, 7, 30, 90, 365];

    let from = $state(untrack(() => period.from));
    let to = $state(untrack(() => period.to));

    function setRange(days: number): void {
        router.get(
            '/admin/analytics',
            { days },
            { preserveState: false, preserveScroll: true },
        );
    }

    function applyCustomRange(): void {
        router.get(
            '/admin/analytics',
            { from, to },
            { preserveState: false, preserveScroll: true },
        );
    }

    /** Инлайновый SVG-график: без внешних CDN и npm-зависимостей. */
    function polyline(values: number[], width = 600, height = 120): string {
        const max = Math.max(1, ...values);

        return values
            .map((value, index) => {
                const x =
                    values.length === 1
                        ? 0
                        : (index / (values.length - 1)) * width;
                const y = height - (value / max) * height;

                return `${x.toFixed(1)},${y.toFixed(1)}`;
            })
            .join(' ');
    }

    const maxTagCount = $derived(
        Math.max(1, ...topTags.map((tag) => tag.post_count)),
    );

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleDateString();
</script>

<AppHead title={$t('admin.analytics')} />

<div class="flex flex-col gap-5" data-page="admin-analytics-dashboard">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <div class="grid gap-1">
            <h1 class="text-lg font-semibold">{$t('admin.analytics')}</h1>
            <p class="text-muted-foreground text-xs">
                {period.from} — {period.to}
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-1">
            {#each ranges as days (days)}
                <Button
                    size="sm"
                    variant={period.days === days ? 'default' : 'outline'}
                    onclick={() => setRange(days)}
                >
                    {days === 1
                        ? $t('admin.period_day')
                        : `${days} ${$t('admin.period_days')}`}
                </Button>
            {/each}

            <label class="grid gap-0.5 text-[10px]">
                {$t('admin.period_from')}
                <input
                    type="date"
                    bind:value={from}
                    class="border-input h-8 rounded-md border bg-transparent px-2 text-xs"
                />
            </label>
            <label class="grid gap-0.5 text-[10px]">
                {$t('admin.period_to')}
                <input
                    type="date"
                    bind:value={to}
                    class="border-input h-8 rounded-md border bg-transparent px-2 text-xs"
                />
            </label>
            <Button size="sm" variant="outline" onclick={applyCustomRange}>
                {$t('common.apply')}
            </Button>
        </div>
    </header>

    <dl class="grid gap-2 sm:grid-cols-3 lg:grid-cols-5">
        {#each [{ label: $t('posts.upload_title'), value: totals.period_posts }, { label: $t('admin.period_views'), value: totals.period_views }, { label: $t('common.comments'), value: totals.period_comments }, { label: $t('admin.period_users'), value: totals.period_users }, { label: $t('admin.period_searches'), value: totals.period_searches }] as item (item.label)}
            <div class="rounded-lg border p-3">
                <dt class="text-muted-foreground text-xs">{item.label}</dt>
                <dd class="text-lg font-semibold">{item.value}</dd>
            </div>
        {/each}
    </dl>

    <section class="grid gap-3 rounded-lg border p-3">
        <h2 class="text-sm font-semibold">{$t('admin.analytics_dynamics')}</h2>

        <div class="grid gap-3">
            {#each [{ label: $t('posts.upload_title'), values: series.map((p) => p.posts), class: 'stroke-emerald-500' }, { label: $t('admin.period_views'), values: series.map((p) => p.views), class: 'stroke-sky-500' }, { label: $t('common.comments'), values: series.map((p) => p.comments), class: 'stroke-amber-500' }, { label: $t('admin.period_users'), values: series.map((p) => p.users), class: 'stroke-violet-500' }] as chart (chart.label)}
                <div class="grid gap-1">
                    <div class="flex items-center justify-between text-xs">
                        <span>{chart.label}</span>
                        <span class="text-muted-foreground">
                            {Math.max(0, ...chart.values)}
                            {$t('admin.per_day_max')}
                        </span>
                    </div>
                    <svg
                        viewBox="0 0 600 120"
                        class="h-24 w-full"
                        preserveAspectRatio="none"
                        role="img"
                    >
                        <polyline
                            points={polyline(chart.values)}
                            fill="none"
                            class={chart.class}
                            stroke-width="2"
                            vector-effect="non-scaling-stroke"
                        />
                    </svg>
                </div>
            {/each}
        </div>
    </section>

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('admin.top_tags')}</h2>

        {#if topTags.length === 0}
            <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
        {:else}
            <div class="grid gap-1">
                {#each topTags as tag (tag.name)}
                    <div class="flex items-center gap-2 text-sm">
                        <span class="w-40 truncate font-mono text-xs">
                            {tag.name}
                        </span>
                        <div
                            class="bg-muted h-2 flex-1 overflow-hidden rounded"
                        >
                            <div
                                class="bg-primary h-full"
                                style={`width: ${(tag.post_count / maxTagCount) * 100}%`}
                            ></div>
                        </div>
                        <span
                            class="text-muted-foreground w-12 text-right text-xs"
                        >
                            {tag.post_count}
                        </span>
                    </div>
                {/each}
            </div>
        {/if}
    </section>

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('admin.top_posts')}</h2>

        {#if topPosts.length === 0}
            <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
        {:else}
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-2 font-medium">
                                {$t('common.posts')}
                            </th>
                            <th class="p-2 font-medium">{$t('admin.score')}</th>
                            <th class="p-2 font-medium">
                                {$t('posts.rating')}
                            </th>
                            <th class="p-2 font-medium">
                                {$t('common.created_at')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each topPosts as post (post.ulid)}
                            <tr class="border-t">
                                <td class="p-2">
                                    <div class="flex items-center gap-2">
                                        {#if post.preview}
                                            <img
                                                src={post.preview}
                                                alt=""
                                                class="h-10 w-10 rounded object-cover"
                                            />
                                        {/if}
                                        <Link
                                            href={`/posts/${post.ulid}`}
                                            class="font-mono text-xs hover:underline"
                                        >
                                            {post.ulid}
                                        </Link>
                                    </div>
                                </td>
                                <td class="p-2">{post.score}</td>
                                <td class="text-muted-foreground p-2">
                                    {post.rating}
                                </td>
                                <td class="text-muted-foreground p-2">
                                    {formatDate(post.created_at)}
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    </section>

    <section class="text-muted-foreground grid gap-1 text-xs">
        <p>{$t('admin.analytics_stub')}</p>
        <p>
            {$t('common.posts')}: {totals.posts} · {$t('admin.users')}: {totals.users}
            · {$t('common.comments')}: {totals.comments} ·
            {$t('common.tags')}: {totals.tags}
        </p>
    </section>
</div>
