<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { dateTimeAttr, formatDateTime } from '@/lib/datetime';
    import { cn } from '@/lib/utils';
    import { TagPill } from '@/components/tags';
    import { UserAvatar } from '@/components/users';
    import { Button } from '@/components/ui/button';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';
    import type { CommentItem } from '@/types/comment';

    let {
        comments,
        onReply,
        onEdited,
        currentUserId = null,
        class: className = '',
    }: {
        comments: CommentItem[];
        /** Клик по «Ответить»: форма ответа открывается под комментарием. */
        onReply?: (comment: CommentItem) => void;
        /** Локальное обновление после правки (живой список не берёт props). */
        onEdited?: (ulid: string, body: string) => void;
        /** id зрителя — по нему показываем «Редактировать» у своих комментариев. */
        currentUserId?: number | null;
        class?: string;
    } = $props();

    let editingUlid = $state<string | null>(null);
    let editBody = $state('');

    const isOwn = (comment: CommentItem): boolean =>
        currentUserId !== null && comment.author?.id === currentUserId;

    function startEdit(comment: CommentItem): void {
        editingUlid = comment.ulid;
        editBody = comment.body;
    }

    function saveEdit(comment: CommentItem): void {
        router.patch(
            `/comments/${comment.ulid}`,
            { body: editBody },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    onEdited?.(comment.ulid, editBody);
                    editingUlid = null;
                },
            },
        );
    }

    /** Ответы — один уровень: под корнем плоский список по времени. */
    const roots = $derived(comments.filter((comment) => !comment.parent_ulid));

    /**
     * B1: ответы группируются один раз ($derived-Map), а не пересчитываются
     * `filter()` на каждый корень при каждом рендере (было O(n²) на 1000+).
     */
    const repliesByParent = $derived.by(() => {
        const map = new Map<string, CommentItem[]>();

        for (const comment of comments) {
            if (!comment.parent_ulid) {
                continue;
            }

            const bucket = map.get(comment.parent_ulid) ?? [];
            bucket.push(comment);
            map.set(comment.parent_ulid, bucket);
        }

        return map;
    });

    const repliesOf = (root: CommentItem): CommentItem[] =>
        repliesByParent.get(root.ulid) ?? [];
</script>

{#snippet commentBody(comment: CommentItem)}
    {#if editingUlid === comment.ulid}
        <div class="mt-2 grid gap-2">
            <Textarea bind:value={editBody} rows={3} />
            <div class="flex gap-2">
                <Button size="sm" onclick={() => saveEdit(comment)}>
                    {$t('common.save')}
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    onclick={() => (editingUlid = null)}
                >
                    {$t('common.cancel')}
                </Button>
            </div>
        </div>
    {:else}
        <p class="mt-2 text-sm whitespace-pre-line">{comment.body}</p>
        {#if comment.edited_at}
            <span class="text-muted-foreground text-xs">
                ({$t('common.edited')})
            </span>
        {/if}
    {/if}
{/snippet}

{#if comments.length === 0}
    <p class="text-muted-foreground text-sm">{$t('common.comments_empty')}</p>
{:else}
    <ul data-slot="comment-list" class={cn('grid gap-3', className)}>
        {#each roots as comment (comment.ulid)}
            <li class="rounded-lg border p-3" data-slot="comment">
                <div class="flex items-center gap-2">
                    <UserAvatar name={comment.author?.name ?? '?'} size="sm" />
                    <span class="text-sm font-medium">
                        {comment.author?.name ?? '—'}
                    </span>
                    <span class="text-muted-foreground text-xs">
                        <time datetime={dateTimeAttr(comment.created_at)}>
                            {formatDateTime(comment.created_at)}
                        </time>
                    </span>
                    {#if comment.is_spam}
                        <TagPill name="spam" category="meta" />
                    {/if}
                    <div class="ml-auto flex items-center gap-3">
                        {#if isOwn(comment) && editingUlid !== comment.ulid}
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground text-xs underline-offset-2 hover:underline"
                                data-test="comment-edit"
                                onclick={() => startEdit(comment)}
                            >
                                {$t('common.edit')}
                            </button>
                        {/if}
                        {#if onReply}
                            <button
                                type="button"
                                class="text-muted-foreground hover:text-foreground text-xs underline-offset-2 hover:underline"
                                data-test="comment-reply"
                                onclick={() => onReply(comment)}
                            >
                                {$t('common.comment_reply')}
                            </button>
                        {/if}
                    </div>
                </div>

                {@render commentBody(comment)}

                {#if repliesOf(comment).length > 0}
                    <ul
                        class="mt-3 grid gap-2 border-l pl-3"
                        data-slot="comment-replies"
                    >
                        {#each repliesOf(comment) as reply (reply.ulid)}
                            <li
                                class="bg-muted/40 rounded-md p-2"
                                data-slot="comment-reply"
                            >
                                <div class="flex items-center gap-2">
                                    <UserAvatar
                                        name={reply.author?.name ?? '?'}
                                        size="sm"
                                    />
                                    <span class="text-sm font-medium">
                                        {reply.author?.name ?? '—'}
                                    </span>
                                    <span class="text-muted-foreground text-xs">
                                        <time
                                            datetime={dateTimeAttr(
                                                reply.created_at,
                                            )}
                                        >
                                            {formatDateTime(reply.created_at)}
                                        </time>
                                    </span>
                                    {#if reply.is_spam}
                                        <TagPill name="spam" category="meta" />
                                    {/if}
                                    {#if isOwn(reply) && editingUlid !== reply.ulid}
                                        <button
                                            type="button"
                                            class="text-muted-foreground hover:text-foreground ml-auto text-xs underline-offset-2 hover:underline"
                                            onclick={() => startEdit(reply)}
                                        >
                                            {$t('common.edit')}
                                        </button>
                                    {/if}
                                </div>
                                {@render commentBody(reply)}
                            </li>
                        {/each}
                    </ul>
                {/if}
            </li>
        {/each}
    </ul>
{/if}
