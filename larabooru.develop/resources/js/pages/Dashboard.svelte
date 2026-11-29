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
        queue: number | null;
    }

    let { stats }: { stats: Stats } = $props();

    const queueLabel = $derived(
        stats.queue === null
            ? $t('dashboard.queue_unknown')
            : String(stats.queue),
    );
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

        <Card>
            <CardHeader>
                <CardTitle>{$t('dashboard.queue')}</CardTitle>
            </CardHeader>
            <CardContent class="flex flex-col items-start gap-1 text-sm">
                <span class="text-2xl font-semibold">{queueLabel}</span>
                <div class="flex flex-col items-start gap-0.5">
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
                </div>
            </CardContent>
        </Card>
    </div>
</div>
