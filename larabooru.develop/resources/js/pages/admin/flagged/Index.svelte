<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogFooter,
        DialogTitle,
        DialogTrigger,
    } from '@/components/ui/dialog';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { subscribeEcho } from '@/composables/useEcho';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';

    type FlagRow = {
        id: number;
        post_ulid: string | null;
        post_preview: string | null;
        reason: string | null;
        reporter: string | null;
        is_resolved: boolean;
        resolved_at: string | null;
        created_at: string;
    };

    /** Props — docs/props-contract.md, `Admin/Flagged/Index` (10.3). */
    interface Props {
        flaggedPosts: {
            data: FlagRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        stats: { total_pending: number; resolved_today: number };
        can: { resolve: boolean };
    }

    let { flaggedPosts, stats, can }: Props = $props();

    // Real-time: канал `moderation.queue`, событие `PostFlagged` (ADR-0021).
    $effect(() => {
        const stop = subscribeEcho(
            'private',
            channels.moderationQueue,
            'PostFlagged',
            () => router.reload({ only: ['flaggedPosts', 'stats'] }),
        );

        return stop;
    });

    function resolve(id: number, deletePost = false): void {
        router.patch(
            `/admin/flagged/${id}/resolve`,
            deletePost ? { delete_post: true } : {},
            { preserveScroll: true },
        );
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.flagged_posts')} />

<div class="flex flex-col gap-4" data-page="admin-flagged-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">{$t('common.flagged_posts')}</h1>
        <p class="text-muted-foreground text-sm">
            {$t('admin.pending_flags')}:
            <span class="text-foreground font-semibold">
                {stats.total_pending}
            </span>
            · {$t('admin.resolved_today')}: {stats.resolved_today}
        </p>
    </header>

    {#if flaggedPosts.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.posts')}</th>
                        <th class="p-2 font-medium">{$t('common.author')}</th>
                        <th class="p-2 font-medium">{$t('common.reason')}</th>
                        <th class="p-2 font-medium">
                            {$t('common.created_at')}
                        </th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each flaggedPosts.data as flag (flag.id)}
                        <tr class="border-t">
                            <td class="p-2">
                                <div class="flex items-center gap-2">
                                    {#if flag.post_preview}
                                        <img
                                            src={flag.post_preview}
                                            alt=""
                                            class="h-10 w-10 rounded object-cover"
                                        />
                                    {/if}
                                    {#if flag.post_ulid}
                                        <Link
                                            href={`/posts/${flag.post_ulid}`}
                                            class="font-mono text-xs hover:underline"
                                        >
                                            {flag.post_ulid}
                                        </Link>
                                    {:else}
                                        —
                                    {/if}
                                </div>
                            </td>
                            <td class="text-muted-foreground p-2">
                                {flag.reporter ?? '—'}
                            </td>
                            <td class="p-2">{flag.reason ?? '—'}</td>
                            <td class="text-muted-foreground p-2">
                                {formatDate(flag.created_at)}
                            </td>
                            <td class="p-2 text-right">
                                {#if can.resolve}
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onclick={() => resolve(flag.id)}
                                        >
                                            {$t('admin.resolve')}
                                        </Button>

                                        <Dialog>
                                            <DialogTrigger asChild>
                                                {#snippet children(
                                                    triggerProps,
                                                )}
                                                    <Button
                                                        variant="destructive"
                                                        size="sm"
                                                        {...triggerProps}
                                                    >
                                                        {$t(
                                                            'admin.delete_post',
                                                        )}
                                                    </Button>
                                                {/snippet}
                                            </DialogTrigger>
                                            <DialogContent>
                                                <DialogTitle>
                                                    {$t('admin.delete_post')}
                                                </DialogTitle>
                                                <DialogDescription>
                                                    {$t(
                                                        'admin.confirm_delete_post',
                                                    )}
                                                </DialogDescription>
                                                <DialogFooter class="gap-2">
                                                    <DialogClose asChild>
                                                        {#snippet children(
                                                            closeProps,
                                                        )}
                                                            <Button
                                                                variant="secondary"
                                                                {...closeProps}
                                                            >
                                                                {$t(
                                                                    'common.cancel',
                                                                )}
                                                            </Button>
                                                        {/snippet}
                                                    </DialogClose>
                                                    <Button
                                                        variant="destructive"
                                                        onclick={() =>
                                                            resolve(
                                                                flag.id,
                                                                true,
                                                            )}
                                                    >
                                                        {$t(
                                                            'admin.delete_post',
                                                        )}
                                                    </Button>
                                                </DialogFooter>
                                            </DialogContent>
                                        </Dialog>
                                    </div>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={flaggedPosts.links} />
</div>
