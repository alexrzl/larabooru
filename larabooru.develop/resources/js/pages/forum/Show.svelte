<script lang="ts">
    import { Link, router, useForm, usePage } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { toast } from 'svelte-sonner';
    import AppHead from '@/components/AppHead.svelte';
    import ForumTopicModal from '@/components/forum/ForumTopicModal.svelte';
    import InputError from '@/components/InputError.svelte';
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
    import { Textarea } from '@/components/ui/textarea';
    import { subscribeEcho } from '@/composables/useEcho';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';

    type TopicRow = {
        ulid: string;
        title: string;
        creator_name: string | null;
        is_sticky: boolean;
        is_locked: boolean;
        response_count: number;
        created_at: string | null;
    };

    type PostRow = {
        ulid: string;
        parent_id: number | null;
        /** Родитель для вложенного рендера: ответы — один уровень. */
        parent_ulid?: string | null;
        body: string;
        creator_name: string | null;
        created_at: string | null;
    };

    /** Props — docs/props-contract.md, `Forum/TopicShow` (10.3). */
    interface Props {
        topic: TopicRow;
        posts: PostRow[];
        can: {
            reply: boolean;
            lock: boolean;
            sticky: boolean;
            moderate: boolean;
            update: boolean;
        };
    }

    let { topic, posts, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));

    // Real-time: новый ответ приходит по каналу `forum.topic.{ulid}`.
    let livePosts = $state<PostRow[]>(untrack(() => posts));

    const form = useForm({ body: '', parent_ulid: '' });

    /** Ответ на сообщение: ULID родителя и подпись автора для плашки. */
    let replyTo = $state<{ ulid: string; authorName: string } | null>(null);

    $effect(() => {
        const ulid = topic.ulid;

        const stop = subscribeEcho(
            'public',
            channels.forumTopic(ulid),
            'ForumReplyPosted',
            (payload) => {
                // Ответ может прийти дважды: событие по WS и тот же ответ в props
                // после Inertia-редиректа формы. Дубль ULID ломал `{#each … (post.ulid)}`.
                if (
                    livePosts.some(
                        (item) => item.ulid === payload.forum_post_ulid,
                    )
                ) {
                    return;
                }

                livePosts = [
                    ...livePosts,
                    {
                        ulid: payload.forum_post_ulid,
                        parent_id: null,
                        parent_ulid: payload.parent_ulid ?? null,
                        body: payload.body,
                        creator_name: payload.author.name,
                        created_at: payload.created_at,
                    },
                ];
            },
        );

        return stop;
    });

    /** Корни и ответы: один уровень вложенности, как у комментариев. */
    const roots = $derived(livePosts.filter((post) => !post.parent_ulid));
    const repliesOf = (root: PostRow): PostRow[] =>
        livePosts.filter((post) => post.parent_ulid === root.ulid);

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.parent_ulid = replyTo?.ulid ?? '';

        form.post(`/forum/${topic.ulid}/replies`, {
            preserveScroll: true,
            onStart: () => toast.info($t('common.sending')),
            onSuccess: () => {
                toast.success($t('common.message_sent_hint'));
                form.reset('body', 'parent_ulid');
                replyTo = null;
            },
        });
    }

    function toggleLock(): void {
        router.patch(
            `/forum/${topic.ulid}`,
            { title: topic.title, is_locked: !topic.is_locked },
            { preserveScroll: true },
        );
    }

    function destroyTopic(): void {
        router.delete(`/forum/${topic.ulid}`);
    }

    function destroyPost(ulid: string): void {
        router.delete(`/forum/${topic.ulid}/replies/${ulid}`, {
            preserveScroll: true,
        });
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={topic.title} />

<div class="flex flex-col gap-5" data-page="forum-show">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <div class="grid gap-1">
            <h1 class="text-lg font-semibold">{topic.title}</h1>
            <p class="text-muted-foreground text-sm">
                {topic.creator_name ?? '—'} · {formatDate(topic.created_at)} ·
                {$t('forum.replies')}: {topic.response_count}
                {#if topic.is_sticky}· {$t('forum.forum_sticky')}{/if}
                {#if topic.is_locked}· {$t('forum.forum_locked')}{/if}
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            {#if can.update}
                <Button
                    variant="outline"
                    size="sm"
                    type="button"
                    onclick={() => openModal('edit')}
                >
                    {$t('common.edit')}
                </Button>
            {/if}

            {#if can.lock}
                <Button variant="outline" size="sm" onclick={toggleLock}>
                    {topic.is_locked
                        ? $t('forum.forum_reply')
                        : $t('common.lock')}
                </Button>
            {/if}

            {#if can.moderate}
                <Dialog>
                    <DialogTrigger asChild>
                        {#snippet children(triggerProps)}
                            <Button
                                variant="destructive"
                                size="sm"
                                {...triggerProps}
                            >
                                {$t('common.delete')}
                            </Button>
                        {/snippet}
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>{$t('common.delete')}</DialogTitle>
                        <DialogDescription>
                            {$t('forum.confirm_delete_topic')}
                        </DialogDescription>
                        <DialogFooter class="gap-2">
                            <DialogClose asChild>
                                {#snippet children(closeProps)}
                                    <Button variant="secondary" {...closeProps}>
                                        {$t('common.cancel')}
                                    </Button>
                                {/snippet}
                            </DialogClose>
                            <Button
                                variant="destructive"
                                onclick={destroyTopic}
                            >
                                {$t('common.delete')}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            {/if}
        </div>
    </header>

    {#if livePosts.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        {#snippet postItem(post: PostRow, nested: boolean)}
            <div class="rounded-lg border p-3 {nested ? 'bg-muted/40' : ''}">
                <div
                    class="text-muted-foreground flex items-center gap-2 text-xs"
                >
                    <span class="text-foreground text-sm font-medium">
                        {post.creator_name ?? '—'}
                    </span>
                    <span>{formatDate(post.created_at)}</span>

                    {#if can.reply}
                        <button
                            type="button"
                            class="hover:text-foreground ml-auto text-xs underline-offset-2 hover:underline"
                            data-test="forum-reply"
                            onclick={() =>
                                (replyTo = {
                                    ulid: post.ulid,
                                    authorName: post.creator_name ?? '',
                                })}
                        >
                            {$t('common.comment_reply')}
                        </button>
                    {/if}

                    {#if can.moderate}
                        <Dialog>
                            <DialogTrigger asChild>
                                {#snippet children(triggerProps)}
                                    <button
                                        type="button"
                                        class="text-destructive ml-auto text-xs hover:underline"
                                        {...triggerProps}
                                    >
                                        {$t('common.delete')}
                                    </button>
                                {/snippet}
                            </DialogTrigger>
                            <DialogContent>
                                <DialogTitle>{$t('common.delete')}</DialogTitle>
                                <DialogDescription>
                                    {$t('forum.confirm_delete_reply')}
                                </DialogDescription>
                                <DialogFooter class="gap-2">
                                    <DialogClose asChild>
                                        {#snippet children(closeProps)}
                                            <Button
                                                variant="secondary"
                                                {...closeProps}
                                            >
                                                {$t('common.cancel')}
                                            </Button>
                                        {/snippet}
                                    </DialogClose>
                                    <Button
                                        variant="destructive"
                                        onclick={() => destroyPost(post.ulid)}
                                    >
                                        {$t('common.delete')}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    {/if}
                </div>
                <p class="mt-2 text-sm whitespace-pre-line">{post.body}</p>
            </div>
        {/snippet}

        <ul class="grid gap-3" data-slot="forum-posts">
            {#each roots as post (post.ulid)}
                <li>
                    {@render postItem(post, false)}

                    {#if repliesOf(post).length > 0}
                        <ul
                            class="mt-2 grid gap-2 border-l pl-3"
                            data-slot="forum-replies"
                        >
                            {#each repliesOf(post) as reply (reply.ulid)}
                                <li>{@render postItem(reply, true)}</li>
                            {/each}
                        </ul>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}

    {#if can.reply}
        <form class="grid gap-2 rounded-lg border p-3" onsubmit={submit}>
            {#if replyTo}
                <div
                    class="bg-muted/40 text-muted-foreground flex items-center justify-between gap-2 rounded-md px-2 py-1 text-xs"
                    data-slot="forum-reply-banner"
                >
                    <span>
                        {$t('common.comment_reply_to')}:
                        <span class="text-foreground">
                            {replyTo.authorName}
                        </span>
                    </span>
                    <button
                        type="button"
                        class="hover:text-foreground underline-offset-2 hover:underline"
                        onclick={() => (replyTo = null)}
                    >
                        {$t('common.comment_reply_cancel')}
                    </button>
                </div>
            {/if}

            <Textarea
                bind:value={form.body}
                rows={3}
                placeholder={$t('forum.forum_reply')}
            />
            <InputError message={form.errors.body} />
            <div>
                <Button
                    type="submit"
                    loading={form.processing}
                    disabled={form.body === ''}
                >
                    {$t('forum.forum_reply')}
                </Button>
            </div>
        </form>
    {:else if topic.is_locked}
        <p class="text-muted-foreground text-sm">
            {$t('forum.forum_topic_locked')}
        </p>
    {/if}
</div>

{#if modal.name === 'edit'}
    <ForumTopicModal mode="edit" {topic} moderate={can.moderate} />
{/if}
