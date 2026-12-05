<script module lang="ts">
    import { dashboard } from '@/routes';
    import { translate } from '@/stores/locale';

    export const layout = {
        breadcrumbs: [
            {
                title: translate('dashboard.title'),
                href: dashboard(),
            },
        ],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import {
        Card,
        CardContent,
        CardHeader,
        CardTitle,
    } from '@/components/ui/card';
    import { t } from '@/stores/locale';

    interface Stats {
        posts: {
            total: number;
            active: number;
            pending: number;
            flagged: number;
            deleted: number;
        };
        comments: { total: number; spam: number };
        users: number;
        flags: number;
    }

    interface ActivityPoint {
        date: string;
        posts: number;
        views: number;
        comments: number;
        users: number;
    }

    interface Activity {
        days: number;
        from: string;
        to: string;
        series: ActivityPoint[];
    }

    interface Queues {
        items: { name: string; size: number | null }[];
        total: number | null;
        failed: number | null;
        tasks: { pending: number; failed: number };
    }

    /** Props — docs/props-contract.md, §10.4 (волна 16). */
    let {
        stats,
        activity,
        queues,
        can,
    }: {
        stats: Stats;
        activity: Activity;
        queues: Queues;
        can: { view_horizon: boolean };
    } = $props();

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

    const charts = $derived([
        {
            key: 'posts',
            label: $t('dashboard.activity_posts'),
            values: activity.series.map((point) => point.posts),
            stroke: 'stroke-emerald-500',
            dot: 'bg-emerald-500',
        },
        {
            key: 'views',
            label: $t('dashboard.activity_views'),
            values: activity.series.map((point) => point.views),
            stroke: 'stroke-sky-500',
            dot: 'bg-sky-500',
        },
        {
            key: 'comments',
            label: $t('dashboard.activity_comments'),
            values: activity.series.map((point) => point.comments),
            stroke: 'stroke-amber-500',
            dot: 'bg-amber-500',
        },
        {
            key: 'users',
            label: $t('dashboard.activity_users'),
            values: activity.series.map((point) => point.users),
            stroke: 'stroke-violet-500',
            dot: 'bg-violet-500',
        },
    ]);

    const activityTotal = $derived(
        activity.series.reduce(
            (sum, point) =>
                sum + point.posts + point.views + point.comments + point.users,
            0,
        ),
    );

    const queueUnknown = $derived($t('dashboard.queue_unknown'));
</script>

<AppHead title={$t('dashboard.title')} />

<div class="flex h-full flex-1 flex-col gap-6 p-4">
    <div class="flex flex-col gap-1">
        <h1 class="text-2xl font-semibold">{$t('dashboard.title')}</h1>
        <p class="text-muted-foreground text-sm">{$t('dashboard.subtitle')}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card>
            <CardHeader>
                <CardTitle>{$t('dashboard.posts')}</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-1 text-sm">
                <div class="flex items-baseline justify-between">
                    <span class="text-muted-foreground">
                        {$t('dashboard.active')}
                    </span>
                    <span class="text-xl font-semibold">
                        {stats.posts.active}
                    </span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-muted-foreground">
                        {$t('dashboard.pending')}
                    </span>
                    <span class="font-medium">{stats.posts.pending}</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-muted-foreground">
                        {$t('dashboard.flagged')}
                    </span>
                    <span class="font-medium">{stats.posts.flagged}</span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-muted-foreground">
                        {$t('dashboard.deleted')}
                    </span>
                    <span class="font-medium">{stats.posts.deleted}</span>
                </div>
                <div
                    class="mt-1 flex items-baseline justify-between border-t pt-1"
                >
                    <span class="text-muted-foreground">
                        {$t('dashboard.posts')}
                    </span>
                    <span class="font-medium">{stats.posts.total}</span>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>{$t('dashboard.comments')}</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col gap-1 text-sm">
                <div class="flex items-baseline justify-between">
                    <span class="text-muted-foreground">
                        {$t('dashboard.comments')}
                    </span>
                    <span class="text-xl font-semibold">
                        {stats.comments.total}
                    </span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="text-muted-foreground">
                        {$t('dashboard.spam')}
                    </span>
                    <span class="font-medium">{stats.comments.spam}</span>
                </div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>{$t('dashboard.flags')}</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col items-start gap-1 text-sm">
                <span class="text-2xl font-semibold">{stats.flags}</span>
                <Link
                    href="/admin/flagged"
                    class="text-primary text-sm underline-offset-4 hover:underline"
                >
                    {$t('dashboard.open_queue')}
                </Link>
            </CardContent>
        </Card>

        <div data-slot="dashboard-queues" class="min-w-0">
            <Card>
                <CardHeader>
                    <CardTitle>{$t('dashboard.queue')}</CardTitle>
                </CardHeader>
                <CardContent class="flex flex-col gap-1 text-sm">
                    {#each queues.items as item (item.name)}
                        <div class="flex items-baseline justify-between gap-2">
                            <span
                                class="text-muted-foreground font-mono text-xs"
                            >
                                {item.name}
                            </span>
                            <span class="font-medium">
                                {item.size === null ? queueUnknown : item.size}
                            </span>
                        </div>
                    {/each}

                    <div
                        class="mt-1 flex items-baseline justify-between gap-2 border-t pt-1"
                    >
                        <span class="text-muted-foreground">
                            {$t('dashboard.queue_total')}
                        </span>
                        <span class="font-semibold">
                            {queues.total === null
                                ? queueUnknown
                                : queues.total}
                        </span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-muted-foreground">
                            {$t('dashboard.queue_failed')}
                        </span>
                        <span class="font-medium">
                            {queues.failed === null
                                ? queueUnknown
                                : queues.failed}
                        </span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-muted-foreground">
                            {$t('dashboard.tasks_pending')}
                        </span>
                        <span class="font-medium">{queues.tasks.pending}</span>
                    </div>
                    <div class="flex items-baseline justify-between gap-2">
                        <span class="text-muted-foreground">
                            {$t('dashboard.tasks_failed')}
                        </span>
                        <span class="font-medium">{queues.tasks.failed}</span>
                    </div>

                    <div
                        class="mt-1 flex flex-col items-start gap-0.5 border-t pt-1"
                    >
                        <Link
                            href="/admin/jobs"
                            class="text-primary text-sm underline-offset-4 hover:underline"
                        >
                            {$t('dashboard.open_jobs')}
                        </Link>
                        <Link
                            href="/admin/users"
                            class="text-primary text-sm underline-offset-4 hover:underline"
                        >
                            {$t('dashboard.open_users')}
                        </Link>
                        <Link
                            href="/admin/analytics"
                            class="text-primary text-sm underline-offset-4 hover:underline"
                        >
                            {$t('dashboard.open_analytics')}
                        </Link>
                        {#if can.view_horizon}
                            <Link
                                href="/horizon"
                                class="text-primary text-sm underline-offset-4 hover:underline"
                                data-slot="dashboard-horizon-link"
                            >
                                {$t('dashboard.horizon')}
                            </Link>
                        {/if}
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>

    <div data-slot="dashboard-activity" class="min-w-0">
        <Card>
            <CardHeader
                class="flex flex-row flex-wrap items-center justify-between gap-2"
            >
                <CardTitle>{$t('dashboard.activity')}</CardTitle>
                <span class="text-muted-foreground text-xs">
                    {activity.from} — {activity.to}
                </span>
            </CardHeader>
            <CardContent>
                {#if activityTotal === 0}
                    <p
                        class="text-muted-foreground text-sm"
                        data-slot="dashboard-activity-empty"
                    >
                        {$t('dashboard.activity_empty')}
                    </p>
                {:else}
                    <svg
                        viewBox="0 0 600 120"
                        preserveAspectRatio="none"
                        class="h-32 w-full"
                        role="img"
                        aria-label={$t('dashboard.activity_aria', {
                            days: activity.days,
                        })}
                    >
                        {#each charts as chart (chart.key)}
                            <polyline
                                points={polyline(chart.values)}
                                fill="none"
                                stroke-width="2"
                                vector-effect="non-scaling-stroke"
                                class={chart.stroke}
                            />
                        {/each}
                    </svg>

                    <div
                        class="mt-2 grid gap-1 text-xs sm:grid-cols-2 lg:grid-cols-4"
                    >
                        {#each charts as chart (chart.key)}
                            <span class="flex items-center gap-1.5">
                                <span
                                    class="inline-block size-2 rounded-full {chart.dot}"
                                    aria-hidden="true"
                                ></span>
                                <span class="text-muted-foreground">
                                    {chart.label}
                                </span>
                                <span class="font-medium">
                                    {chart.values.reduce(
                                        (sum, value) => sum + value,
                                        0,
                                    )}
                                </span>
                            </span>
                        {/each}
                    </div>
                {/if}
            </CardContent>
        </Card>
    </div>
</div>
