<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { subscribeEcho } from '@/composables/useEcho';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';

    type JobRow = {
        ulid: string;
        type: string;
        status: string;
        progress: number;
        error_message: string | null;
        created_at: string | null;
        updated_at: string | null;
    };

    /** Props — `Admin/Jobs/Index` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        jobs: {
            data: JobRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        filters: { status: string };
        statuses: string[];
        can: { retry: boolean; cancel: boolean };
    }

    let { jobs, filters, statuses, can }: Props = $props();

    let status = $state(
        untrack(() => (filters.status === '' ? 'all' : filters.status)),
    );

    // Real-time: канал `admin.dashboard`, событие `JobFailed` (ADR-0021).
    $effect(() => {
        const stop = subscribeEcho(
            'private',
            channels.adminDashboard,
            'JobFailed',
            () => router.reload({ only: ['jobs'] }),
        );

        return stop;
    });

    function applyStatus(value: string): void {
        status = value;
        router.get('/admin/jobs', value === 'all' ? {} : { status: value }, {
            preserveState: true,
        });
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.jobs')} />

<div class="flex flex-col gap-4" data-page="admin-jobs-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.jobs')}
            <span class="text-muted-foreground text-sm font-normal">
                {jobs.meta.total}
            </span>
        </h1>

        <div class="flex items-center gap-2">
            <span class="text-muted-foreground text-xs">
                {$t('admin.job_status')}
            </span>
            <Select value={status} onValueChange={applyStatus}>
                <SelectTrigger class="w-44">
                    {status === 'all' ? $t('admin.status_all') : status}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">
                        {$t('admin.status_all')}
                    </SelectItem>
                    {#each statuses as value (value)}
                        <SelectItem {value}>{value}</SelectItem>
                    {/each}
                </SelectContent>
            </Select>
        </div>
    </header>

    {#if jobs.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('admin.jobs_empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('admin.job_type')}</th>
                        <th class="p-2 font-medium">
                            {$t('admin.job_status')}
                        </th>
                        <th class="p-2 font-medium">
                            {$t('admin.job_progress')}
                        </th>
                        <th class="p-2 font-medium">{$t('admin.job_error')}</th>
                        <th class="p-2 font-medium">
                            {$t('common.created_at')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {#each jobs.data as job (job.ulid)}
                        <tr class="border-t">
                            <td class="p-2 font-mono text-xs">{job.type}</td>
                            <td class="p-2">{job.status}</td>
                            <td class="p-2">
                                <div
                                    class="bg-muted h-2 w-24 overflow-hidden rounded"
                                >
                                    <div
                                        class="bg-primary h-full"
                                        style={`width: ${Math.max(0, Math.min(100, job.progress))}%`}
                                    ></div>
                                </div>
                                <span class="text-muted-foreground text-xs">
                                    {job.progress}%
                                </span>
                            </td>
                            <td class="text-destructive max-w-xs truncate p-2">
                                {job.error_message ?? '—'}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {formatDate(job.created_at)}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    {#if can.retry || can.cancel}
        <p class="text-muted-foreground text-xs">
            Retry/cancel появятся вместе с обработкой задач (Фаза 6).
        </p>
    {/if}

    <PaginationLinks links={jobs.links} />
</div>
