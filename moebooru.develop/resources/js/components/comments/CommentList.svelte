<script lang="ts">
    import { cn } from '@/lib/utils';
    import { TagPill } from '@/components/tags';
    import { UserAvatar } from '@/components/users';
    import { t } from '@/stores/locale';
    import type { CommentItem } from '@/types/comment';

    let {
        comments,
        class: className = '',
    }: {
        comments: CommentItem[];
        class?: string;
    } = $props();

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

{#if comments.length === 0}
    <p class="text-muted-foreground text-sm">{$t('common.comments_empty')}</p>
{:else}
    <ul data-slot="comment-list" class={cn('grid gap-3', className)}>
        {#each comments as comment (comment.ulid)}
            <li class="rounded-lg border p-3" data-slot="comment">
                <div class="flex items-center gap-2">
                    <UserAvatar name={comment.author?.name ?? '?'} size="sm" />
                    <span class="text-sm font-medium">{comment.author?.name ?? '—'}</span>
                    <span class="text-muted-foreground text-xs">{formatDate(comment.created_at)}</span>
                    {#if comment.is_spam}
                        <TagPill name="spam" category="meta" />
                    {/if}
                </div>
                <p class="mt-2 text-sm whitespace-pre-line">{comment.body}</p>
            </li>
        {/each}
    </ul>
{/if}
