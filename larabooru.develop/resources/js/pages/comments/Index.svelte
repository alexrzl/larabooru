<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { t } from '@/stores/locale';

    type CommentRow = {
        ulid: string;
        post_id: number;
        post_ulid: string | null;
        body: string;
        is_spam: boolean;
        created_at: string | null;
        author?: { id: number | null; name: string | null };
    };

    /** Props — `Comments/Index` (docs/props-contract.md; добавлена в AI-Фазе 7.6). */
    interface Props {
        comments: {
            data: CommentRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        can: { moderate: boolean };
    }

    let { comments, can }: Props = $props();

    function toggleSpam(comment: CommentRow): void {
        router.patch(
            `/comments/${comment.ulid}/moderate`,
            {},
            { preserveScroll: true },
        );
    }

    function destroy(comment: CommentRow): void {
        router.delete(`/comments/${comment.ulid}`, { preserveScroll: true });
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={$t('common.comments_moderation')} />

<div class="flex flex-col gap-4" data-page="comments-index">
    <h1 class="text-lg font-semibold">
        {$t('common.comments_moderation')}
        <span class="text-muted-foreground text-sm font-normal">
            {comments.meta.total}
        </span>
    </h1>

    {#if comments.data.length === 0}
        <p class="text-muted-foreground text-sm">
            {$t('common.comments_empty')}
        </p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.author')}</th>
                        <th class="p-2 font-medium">{$t('common.comments')}</th>
                        <th class="p-2 font-medium">
                            {$t('common.created_at')}
                        </th>
                        <th class="p-2 font-medium">{$t('common.status')}</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each comments.data as comment (comment.ulid)}
                        <tr class="border-t">
                            <td class="text-muted-foreground p-2">
                                {comment.author?.name ?? '—'}
                            </td>
                            <td class="p-2">
                                {#if comment.post_ulid}
                                    <a
                                        class="hover:underline"
                                        href={`/posts/${comment.post_ulid}`}
                                    >
                                        {comment.body}
                                    </a>
                                {:else}
                                    {comment.body}
                                {/if}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {formatDate(comment.created_at)}
                            </td>
                            <td class="p-2">
                                {comment.is_spam
                                    ? $t('common.spam')
                                    : $t('common.not_spam')}
                            </td>
                            <td class="flex justify-end gap-2 p-2">
                                {#if can.moderate}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onclick={() => toggleSpam(comment)}
                                    >
                                        {$t('common.moderate')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onclick={() => destroy(comment)}
                                    >
                                        {$t('common.delete')}
                                    </Button>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={comments.links} />
</div>
