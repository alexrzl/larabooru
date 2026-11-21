<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import { t } from '@/stores/locale';

    type AggregateRow = {
        date: string;
        metric: string;
        dimension: string;
        value: number;
    };

    /** Props — `Admin/Analytics/Dashboard` (docs/props-contract.md; AI-Фаза 7.11, заглушка). */
    interface Props {
        totals: { posts: number; users: number; comments: number; tags: number };
        aggregates: AggregateRow[];
    }

    let { totals, aggregates }: Props = $props();
</script>

<AppHead title={$t('common.analytics')} />

<div class="flex flex-col gap-5" data-page="admin-analytics-dashboard">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">{$t('common.analytics')}</h1>
        <p class="text-muted-foreground text-xs">{$t('common.analytics_stub')}</p>
    </header>

    <dl class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
        {#each [
            { label: $t('common.posts'), value: totals.posts },
            { label: $t('common.users'), value: totals.users },
            { label: $t('common.comments'), value: totals.comments },
            { label: $t('common.tags'), value: totals.tags },
        ] as item (item.label)}
            <div class="rounded-lg border p-3">
                <dt class="text-muted-foreground text-xs">{item.label}</dt>
                <dd class="text-lg font-semibold">{item.value}</dd>
            </div>
        {/each}
    </dl>

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('common.analytics_aggregates')}</h2>

        {#if aggregates.length === 0}
            <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
        {:else}
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="p-2 font-medium">{$t('common.created_at')}</th>
                            <th class="p-2 font-medium">{$t('common.job_type')}</th>
                            <th class="p-2 font-medium">{$t('common.dimension')}</th>
                            <th class="p-2 text-right font-medium">{$t('common.value')}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each aggregates as row (row.date + row.metric + row.dimension)}
                            <tr class="border-t">
                                <td class="p-2">{row.date}</td>
                                <td class="p-2 font-mono text-xs">{row.metric}</td>
                                <td class="text-muted-foreground p-2">{row.dimension || '—'}</td>
                                <td class="p-2 text-right">{row.value}</td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    </section>
</div>