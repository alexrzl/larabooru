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

    const form = useForm({ body: '' });

    $effect(() => {
        const ulid = topic.ulid;

        const stop = subscribeEcho('public', channels.forumTopic(ulid), 'ForumReplyPosted', (payload) => {
            // Ответ может прийти дважды: событие по WS и тот же ответ в props
            // после Inertia-редиректа формы. Дубль ULID ломал `{#each … (post.ulid)}`.
            if (livePosts.some((item) => item.ulid === payload.forum_post_ulid)) {
                return;
            }

            livePosts = [
                ...livePosts,
                {
                    ulid: payload.forum_post_ulid,
                    parent_id: null,
                    body: payload.body,
                    creator_name: payload.author.name,
                    created_at: payload.created_at,
                },
            ];
        });

        return stop;
    });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post(`/forum/${topic.ulid}/replies`, {
            preserveScroll: true,
            onStart: () => toast.info($t('common.sending')),
            onSuccess: () => {
                toast.success($t('common.message_sent_hint'));
                form.reset('body');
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
        router.delete(`/forum/${topic.ulid}/replies/${ulid}`, { preserveScroll: true });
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
                <Button variant="outline" size="sm" type="button" onclick={() => openModal('edit')}>
                    {$t('common.edit')}
                </Button>
            {/if}

            {#if can.lock}
                <Button variant="outline" size="sm" onclick={toggleLock}>
                    {topic.is_locked ? $t('forum.forum_reply') : $t('common.lock')}
                </Button>
            {/if}

            {#if can.moderate}
                <Dialog>
                    <DialogTrigger asChild>
                        {#snippet children(triggerProps)}
                            <Button variant="destructive" size="sm" {...triggerProps}>
                                {$t('common.delete')}
                            </Button>
                        {/snippet}
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>{$t('common.delete')}</DialogTitle>
                        <DialogDescription>{$t('forum.confirm_delete_topic')}</DialogDescription>
                        <DialogFooter class="gap-2">
                            <DialogClose asChild>
                                {#snippet children(closeProps)}
                                    <Button variant="secondary" {...closeProps}>
                                        {$t('common.cancel')}
                                    </Button>
                                {/snippet}
                            </DialogClose>
                            <Button variant="destructive" onclick={destroyTopic}>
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
        <ul class="grid gap-3" data-slot="forum-posts">
            {#each livePosts as post (post.ulid)}
                <li class="rounded-lg border p-3">
                    <div class="text-muted-foreground flex items-center gap-2 text-xs">
                        <span class="text-foreground text-sm font-medium">{post.creator_name ?? '—'}</span>
                        <span>{formatDate(post.created_at)}</span>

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
                                    <DialogDescription>{$t('forum.confirm_delete_reply')}</DialogDescription>
                                    <DialogFooter class="gap-2">
                                        <DialogClose asChild>
                                            {#snippet children(closeProps)}
                                                <Button variant="secondary" {...closeProps}>
                                                    {$t('common.cancel')}
                                                </Button>
                                            {/snippet}
                                        </DialogClose>
                                        <Button variant="destructive" onclick={() => destroyPost(post.ulid)}>
                                            {$t('common.delete')}
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        {/if}
                    </div>
                    <p class="mt-2 text-sm whitespace-pre-line">{post.body}</p>
                </li>
            {/each}
        </ul>
    {/if}

    {#if can.reply}
        <form class="grid gap-2 rounded-lg border p-3" onsubmit={submit}>
            <Textarea bind:value={form.body} rows={3} placeholder={$t('forum.forum_reply')} />
            <InputError message={form.errors.body} />
            <div>
                <Button type="submit" loading={form.processing} disabled={form.body === ''}>
                    {$t('forum.forum_reply')}
                </Button>
            </div>
        </form>
    {:else if topic.is_locked}
        <p class="text-muted-foreground text-sm">{$t('forum.forum_topic_locked')}</p>
    {/if}
</div>

{#if modal.name === 'edit'}
    <ForumTopicModal mode="edit" {topic} moderate={can.moderate} />
{/if}
