<script lang="ts">
    import { Link, router, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { CommentForm, CommentList, type CommentItem } from '@/components/comments';
    import { NoteOverlay } from '@/components/notes';
    import { PostGrid } from '@/components/posts';
    import { TagPill } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogClose,
        DialogContent,
        DialogDescription,
        DialogTitle,
        DialogTrigger,
    } from '@/components/ui/dialog';
    import { Textarea } from '@/components/ui/textarea';
    import { subscribeEcho } from '@/composables/useEcho';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';
    import { isVideoPost, type NoteData, type PostCardData } from '@/types/post';
    import type { TagCategory } from '@/types/tag';

    type TagWithCategory = { name: string; category: TagCategory; post_count: number };

    /** Props — docs/props-contract.md, `Posts/Show` (10.3). */
    interface Props {
        post: {
            ulid: string;
            preview_url: string | null;
            sample_url: string | null;
            width: number | null;
            height: number | null;
            rating: string;
            score: number;
            is_favorited: boolean;
            file_ext: string | null;
            source: string | null;
            file_size: number | null;
            md5: string | null;
            parent_id: number | null;
            has_children: boolean;
            favorites_count: number;
            frames_count: number;
            status: string;
            visibility: string;
            files: {
                original: string | null;
                preview: string | null;
                sample: string | null;
                frames: string[];
            };
            tags: TagWithCategory[];
            created_at: string | null;
        };
        comments: CommentItem[];
        notes: NoteData[];
        relatedPosts: PostCardData[];
        tagHistory: {
            tags_before: string[];
            tags_after: string[];
            user: { id: number; name: string } | null;
            created_at: string | null;
        }[];
        can: {
            edit: boolean;
            delete: boolean;
            vote: boolean;
            favorite: boolean;
            flag: boolean;
            comment: boolean;
            add_note: boolean;
        };
    }

    let { post, comments, notes, relatedPosts, tagHistory, can }: Props = $props();

    // Локальное состояние для real-time (события приходят по каналу `post.{ulid}`).
    // `untrack` — берём именно начальное значение props, дальше состояние живёт само.
    let liveComments = $state<CommentItem[]>(untrack(() => comments));
    let liveScore = $state(untrack(() => post.score));
    let favorited = $state(untrack(() => post.is_favorited));

    const video = $derived(isVideoPost(post));
    const media = $derived(post.files.sample ?? post.files.original ?? post.preview_url);

    $effect(() => {
        const ulid = post.ulid;

        const unsubscribe = [
            subscribeEcho('public', channels.post(ulid), 'CommentPosted', (payload) => {
                liveComments = [
                    ...liveComments,
                    {
                        ulid: payload.comment_ulid,
                        post_id: 0,
                        body: payload.body,
                        is_spam: false,
                        created_at: payload.created_at,
                        author: payload.author,
                    },
                ];
            }),
            subscribeEcho('public', channels.post(ulid), 'PostScoreChanged', (payload) => {
                liveScore = payload.new_score;
            }),
            // Заметки и статус приходят без геометрии/полного поста — обновляем props.
            subscribeEcho('public', channels.post(ulid), 'NoteUpdated', () =>
                router.reload({ only: ['notes'] }),
            ),
            subscribeEcho('public', channels.post(ulid), 'PostStatusChanged', () =>
                router.reload({ only: ['post'] }),
            ),
        ];

        return () => unsubscribe.forEach((stop) => stop());
    });

    const flagForm = useForm({ reason: '' });
    const noteForm = useForm({
        type: 'rectangle',
        geometry: { x: 0.1, y: 0.1, w: 0.3, h: 0.2 },
        body: '',
    });

    function vote(score: number): void {
        router.post(`/posts/${post.ulid}/vote`, { score }, { preserveScroll: true });
    }

    function toggleFavorite(): void {
        const method = favorited ? 'delete' : 'post';

        router[method](`/posts/${post.ulid}/favorite`, {}, { preserveScroll: true });
        favorited = !favorited;
    }

    function sendFlag(): void {
        flagForm.post(`/posts/${post.ulid}/flag`, {
            preserveScroll: true,
            onSuccess: () => flagForm.reset('reason'),
        });
    }

    function saveNote(): void {
        noteForm.post(`/posts/${post.ulid}/notes`, {
            preserveScroll: true,
            onSuccess: () => noteForm.reset('body'),
        });
    }
</script>

<AppHead title={post.ulid} />

<div class="flex flex-col gap-6" data-page="posts-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <TagPill name={post.rating} category="meta" />
            <span class="text-muted-foreground">{$t('common.status')}: {post.status}</span>
            <span class="text-muted-foreground">{$t('common.created_at')}: {post.created_at ?? '—'}</span>
            <span data-slot="post-score">{$t('common.sort_score')}: {liveScore}</span>
            <span class="text-muted-foreground">{$t('common.favorites_count')}: {post.favorites_count}</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            {#if can.edit}
                <Button variant="outline" size="sm" asChild>
                    {#snippet children(buttonProps)}
                        <Link href={`/posts/${post.ulid}/edit`} {...buttonProps}>
                            {$t('common.edit')}
                        </Link>
                    {/snippet}
                </Button>
            {/if}

            {#if can.vote}
                <Button variant="outline" size="sm" onclick={() => vote(1)}>
                    {$t('common.vote_up')}
                </Button>
                <Button variant="outline" size="sm" onclick={() => vote(-1)}>
                    {$t('common.vote_down')}
                </Button>
            {/if}

            {#if can.favorite}
                <Button variant="outline" size="sm" onclick={toggleFavorite}>
                    {favorited ? $t('common.unfavorite') : $t('common.favorite')}
                </Button>
            {/if}

            {#if can.flag}
                <Dialog>
                    <DialogTrigger asChild>
                        {#snippet children(triggerProps)}
                            <Button variant="outline" size="sm" {...triggerProps}>
                                {$t('common.flag')}
                            </Button>
                        {/snippet}
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>{$t('common.flag')}</DialogTitle>
                        <DialogDescription>{$t('common.flag_reason')}</DialogDescription>
                        <Textarea bind:value={flagForm.reason} rows={3} />
                        <InputError message={flagForm.errors.reason} />
                        <div class="flex justify-end gap-2">
                            <DialogClose asChild>
                                {#snippet children(closeProps)}
                                    <Button variant="outline" {...closeProps}>
                                        {$t('common.cancel')}
                                    </Button>
                                {/snippet}
                            </DialogClose>
                            <Button loading={flagForm.processing} onclick={sendFlag}>
                                {$t('common.flag_send')}
                            </Button>
                        </div>
                    </DialogContent>
                </Dialog>
            {/if}
        </div>
    </header>

    <!-- Медиа: для видео — `<video>` с постером-кадром, для изображений — `<img>` + оверлей заметок. -->
    <div class="relative mx-auto max-w-4xl overflow-hidden rounded-lg border bg-muted">
        {#if video}
            <!-- svelte-ignore a11y_media_has_caption -->
            <!-- Пользовательское медиа: субтитров у загруженных видео нет. -->
            <video
                src={media ?? undefined}
                poster={post.files.preview ?? undefined}
                controls
                preload="metadata"
                width={post.width ?? undefined}
                height={post.height ?? undefined}
                class="h-auto w-full"
                data-slot="post-video"
            ></video>
        {:else if media !== null}
            <img
                src={media}
                alt=""
                width={post.width ?? undefined}
                height={post.height ?? undefined}
                class="h-auto w-full"
                data-slot="post-image"
            />
        {/if}

        <NoteOverlay notes={notes} />
    </div>

    <dl class="grid gap-1 text-sm sm:grid-cols-2">
        {#if post.source}
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{$t('common.source')}:</dt>
                <dd>
                    <a class="underline" href={post.source} rel="noreferrer noopener" target="_blank">
                        {post.source}
                    </a>
                </dd>
            </div>
        {/if}
        {#if post.file_size !== null}
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{$t('common.file_size')}:</dt>
                <dd>{post.file_size}</dd>
            </div>
        {/if}
    </dl>

    {#if post.tags.length > 0}
        <div class="flex flex-wrap gap-1" data-slot="post-tags">
            {#each post.tags as tag (tag.name)}
                <TagPill
                    name={tag.name}
                    category={tag.category}
                    postCount={tag.post_count}
                    href={`/posts?tags=${tag.name}`}
                />
            {/each}
        </div>
    {/if}

    <section class="grid gap-3">
        <h2 class="text-base font-semibold">{$t('common.notes')}</h2>

        {#if notes.length > 0}
            <ul class="grid gap-1 text-sm">
                {#each notes as note (note.ulid)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">{note.type}</span> — {note.body ?? ''}
                    </li>
                {/each}
            </ul>
        {/if}

        {#if can.add_note}
            <div class="grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_auto] sm:items-end">
                <div class="grid gap-1">
                    <label class="text-xs" for="note-body">{$t('common.note_body')}</label>
                    <Textarea id="note-body" bind:value={noteForm.body} rows={2} />
                    <InputError message={noteForm.errors.geometry ?? noteForm.errors.body} />
                </div>
                <Button loading={noteForm.processing} onclick={saveNote}>
                    {$t('common.note_add')}
                </Button>
            </div>
        {/if}
    </section>

    <section class="grid gap-3">
        <h2 class="text-base font-semibold">{$t('common.comments')}</h2>
        <CommentList comments={liveComments} />
        {#if can.comment}
            <CommentForm postId={0} disabled={false} />
        {/if}
    </section>

    {#if tagHistory.length > 0}
        <section class="grid gap-2">
            <h2 class="text-base font-semibold">{$t('common.tag_history')}</h2>
            <ul class="grid gap-1 text-xs">
                {#each tagHistory as entry, index (index)}
                    <li class="text-muted-foreground">
                        {entry.user?.name ?? '—'} · {entry.created_at ?? ''}:
                        {entry.tags_before.join(' ')} → {entry.tags_after.join(' ')}
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    {#if relatedPosts.length > 0}
        <section class="grid gap-2">
            <h2 class="text-base font-semibold">{$t('common.related_posts')}</h2>
            <PostGrid posts={relatedPosts} />
        </section>
    {/if}
</div>
