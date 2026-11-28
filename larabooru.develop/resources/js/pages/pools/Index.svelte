<script lang="ts">
    import { Link, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import PoolModal from '@/components/pools/PoolModal.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    type PoolRow = {
        ulid: string;
        name: string;
        description: string | null;
        post_count: number;
        is_public: boolean;
        creator_name: string | null;
    };

    /** Props — `Pools/Index` (docs/props-contract.md; добавлена в AI-Фазе 7.8). */
    interface Props {
        pools: {
            data: PoolRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        can: { create: boolean };
    }

    let { pools, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));
</script>

<AppHead title={$t('common.pools')} />

<div class="flex flex-col gap-4" data-page="pools-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.pools')}
            <span class="text-muted-foreground text-sm font-normal">
                {pools.meta.total}
            </span>
        </h1>

        {#if can.create}
            <Button type="button" onclick={() => openModal('create')}>
                {$t('pools.pool_new')}
            </Button>
        {/if}
    </header>

    {#if pools.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('pools.pools_empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.name')}</th>
                        <th class="p-2 font-medium">{$t('common.author')}</th>
                        <th class="p-2 text-right font-medium">
                            {$t('common.posts_count')}
                        </th>
                        <th class="p-2 font-medium">
                            {$t('common.visibility')}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {#each pools.data as pool (pool.ulid)}
                        <tr class="border-t">
                            <td class="p-2">
                                <Link
                                    href={`/pools/${pool.ulid}`}
                                    class="hover:underline"
                                >
                                    {pool.name}
                                </Link>
                            </td>
                            <td class="text-muted-foreground p-2">
                                {pool.creator_name ?? '—'}
                            </td>
                            <td class="p-2 text-right">{pool.post_count}</td>
                            <td class="text-muted-foreground p-2">
                                {pool.is_public ? $t('common.is_public') : '—'}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={pools.links} />
</div>

{#if modal.name === 'create'}
    <PoolModal mode="create" />
{/if}
