<script lang="ts">
    import { cn } from '@/lib/utils';
    import { TagPill } from '@/components/tags';
    import { UserAvatar } from '@/components/users';
    import { t } from '@/stores/locale';
    import type { CommentItem } from '@/types/comment';

    let {
        comments,
        onReply,
        class: className = '',
    }: {
        comments: CommentItem[];
        /** Клик по «Ответить»: форма ответа открывается под комментарием. */
        onReply?: (comment: CommentItem) => void;
        class?: string;
    } = $props();

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();

    /** Ответы — один уровень: под корнем плоский список по времени. */
    const roots = $derived(comments.filter((comment) => !comment.parent_ulid));
    const repliesOf = (root: CommentItem): CommentItem[] =>
        comments.filter((comment) => comment.parent_ulid === root.ulid);
</script>

{#if comments.length === 0}
    <p class="text-muted-foreground text-sm">{$t('common.comments_empty')}</p>
{:else}
    <ul data-slot="comment-list" class={cn('grid gap-3', className)}>
        {#each roots as comment (comment.ulid)}
            <li class="rounded-lg border p-3" data-slot="comment">
                <div class="flex items-center gap-2">
                    <UserAvatar name={comment.author?.name ?? '?'} size="sm" />
                    <span class="text-sm font-medium">{comment.author?.name ?? '—'}</span>
                    <span class="text-muted-foreground text-xs">{formatDate(comment.created_at)}</span>
                    {#if comment.is_spam}
                        <TagPill name="spam" category="meta" />
                    {/if}
                    {#if onReply}
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground ml-auto text-xs underline-offset-2 hover:underline"
                            data-test="comment-reply"
                            onclick={() => onReply(comment)}
                        >
                            {$t('common.comment_reply')}
                        </button>
                    {/if}
                </div>
                <p class="mt-2 text-sm whitespace-pre-line">{comment.body}</p>

                {#if repliesOf(comment).length > 0}
                    <ul class="mt-3 grid gap-2 border-l pl-3" data-slot="comment-replies">
                        {#each repliesOf(comment) as reply (reply.ulid)}
                            <li class="rounded-md bg-muted/40 p-2" data-slot="comment-reply">
                                <div class="flex items-center gap-2">
                                    <UserAvatar name={reply.author?.name ?? '?'} size="sm" />
                                    <span class="text-sm font-medium">{reply.author?.name ?? '—'}</span>
                                    <span class="text-muted-foreground text-xs">
                                        {formatDate(reply.created_at)}
                                    </span>
                                    {#if reply.is_spam}
                                        <TagPill name="spam" category="meta" />
                                    {/if}
                                </div>
                                <p class="mt-1 text-sm whitespace-pre-line">{reply.body}</p>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </li>
        {/each}
    </ul>
{/if}
