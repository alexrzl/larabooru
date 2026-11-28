<script lang="ts">
    import { Link, router, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import BanModal from '@/components/admin/BanModal.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    type BanRow = {
        id: number;
        user: { id: number; name: string; handle: string } | null;
        reason: string | null;
        expires_at: string | null;
        is_active: boolean;
        banned_by_name: string | null;
        created_at: string | null;
    };

    /** Props — `Admin/Bans/Index` (docs/props-contract.md; AI-Фаза 7.11). */
    interface Props {
        bans: {
            data: BanRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        can: { ban: boolean };
    }

    let { bans, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));

    function unban(id: number): void {
        router.delete(`/admin/bans/${id}`, { preserveScroll: true });
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.admin_bans')} />

<div class="flex flex-col gap-4" data-page="admin-bans-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.admin_bans')}
            <span class="text-muted-foreground text-sm font-normal">
                {bans.meta.total}
            </span>
        </h1>

        {#if can.ban}
            <Button
                type="button"
                variant="destructive"
                onclick={() => openModal('create')}
            >
                {$t('admin.ban_user')}
            </Button>
        {/if}
    </header>

    {#if bans.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">
                            {$t('common.admin_users')}
                        </th>
                        <th class="p-2 font-medium">{$t('common.reason')}</th>
                        <th class="p-2 font-medium">
                            {$t('admin.expires_at')}
                        </th>
                        <th class="p-2 font-medium">{$t('admin.banned_by')}</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each bans.data as ban (ban.id)}
                        <tr class="border-t">
                            <td class="p-2">
                                {#if ban.user}
                                    <Link
                                        href={`/admin/users/${ban.user.id}`}
                                        class="hover:underline"
                                    >
                                        {ban.user.name}
                                    </Link>
                                    <div
                                        class="text-muted-foreground font-mono text-xs"
                                    >
                                        @{ban.user.handle}
                                    </div>
                                {:else}
                                    —
                                {/if}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {ban.reason ?? '—'}
                            </td>
                            <td class="p-2">
                                {#if ban.is_active}
                                    {ban.expires_at
                                        ? formatDate(ban.expires_at)
                                        : $t('admin.expires_forever')}
                                {:else}
                                    <span class="text-muted-foreground">
                                        {formatDate(ban.expires_at)} · {$t(
                                            'admin.not_banned',
                                        )}
                                    </span>
                                {/if}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {ban.banned_by_name ?? '—'}
                            </td>
                            <td class="p-2 text-right">
                                {#if can.ban && ban.is_active}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onclick={() => unban(ban.id)}
                                    >
                                        {$t('admin.unban')}
                                    </Button>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={bans.links} />
</div>

{#if modal.name === 'create'}
    <BanModal />
{/if}
