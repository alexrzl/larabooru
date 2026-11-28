<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';

    type JobRow = {
        ulid: string;
        type: string;
        status: string;
        progress: number;
        error_message: string | null;
        data?: Record<string, unknown>;
        created_at: string | null;
        updated_at: string | null;
    };

    /** Props — `Admin/Jobs/Show` (docs/props-contract.md; AI-Фаза 8). */
    interface Props {
        job: JobRow;
        can: { retry: boolean; cancel: boolean };
    }

    let { job, can }: Props = $props();

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.jobs')} />

<div class="flex flex-col gap-5" data-page="admin-jobs-show">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <div class="grid gap-1">
            <h1 class="text-lg font-semibold">{$t('common.jobs')}</h1>
            <p class="text-muted-foreground font-mono text-xs">{job.ulid}</p>
        </div>

        <Button variant="outline" size="sm" asChild>
            {#snippet children(buttonProps)}
                <Link href="/admin/jobs" {...buttonProps}>
                    {$t('common.back')}
                </Link>
            {/snippet}
        </Button>
    </header>

    <dl class="grid gap-2 text-sm sm:grid-cols-2">
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">
                {$t('admin.job_type')}
            </dt>
            <dd class="font-mono">{job.type}</dd>
        </div>
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">
                {$t('admin.job_status')}
            </dt>
            <dd>{job.status}</dd>
        </div>
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">
                {$t('admin.job_progress')}
            </dt>
            <dd>{job.progress}%</dd>
        </div>
        <div class="rounded-lg border p-3">
            <dt class="text-muted-foreground text-xs">
                {$t('common.created_at')}
            </dt>
            <dd>{formatDate(job.created_at)}</dd>
        </div>
    </dl>

    {#if job.error_message}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('admin.job_error')}</h2>
            <pre
                class="bg-muted overflow-x-auto rounded-md p-3 text-xs whitespace-pre-wrap">{job.error_message}</pre>
        </section>
    {/if}

    {#if job.data && Object.keys(job.data).length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('admin.dimension')}</h2>
            <pre
                class="bg-muted overflow-x-auto rounded-md p-3 text-xs">{JSON.stringify(
                    job.data,
                    null,
                    2,
                )}</pre>
        </section>
    {/if}

    {#if can.retry || can.cancel}
        <p class="text-muted-foreground text-xs">
            Retry/cancel появятся вместе с обработкой задач (Фаза 6).
        </p>
    {/if}
</div>
