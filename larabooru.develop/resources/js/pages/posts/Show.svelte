<script lang="ts">
    import { Link, router, useForm, usePage } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import ArrowLeft from '@lucide/svelte/icons/arrow-left';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { CommentForm, CommentList, type CommentItem } from '@/components/comments';
    import { NoteEditor, NoteOverlay } from '@/components/notes';
    import { PostGrid, VoteWidget } from '@/components/posts';
    import { openModal, readModal } from '@/lib/modals';
    import { TagPill } from '@/components/tags';
    import PostEditModal from '@/components/posts/PostEditModal.svelte';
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
            my_vote: number;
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

    const page = usePage();
    const modal = $derived(readModal(page.url));

    // Локальное состояние для real-time (события приходят по каналу `post.{ulid}`).
    // `untrack` — берём именно начальное значение props, дальше состояние живёт само.
    let liveComments = $state<CommentItem[]>(untrack(() => comments));
    let liveScore = $state(untrack(() => post.score));
    let favorited = $state(untrack(() => post.is_favorited));
    /** Редактор заметок скрыт за кнопкой: по умолчанию панель не занимает место. */
    let notesOpen = $state(false);
    /** Ответ на комментарий: ULID родителя и подпись автора для плашки над формой. */
    let replyTo = $state<{ ulid: string; authorName: string } | null>(null);

    const video = $derived(isVideoPost(post));
    const media = $derived(post.files.sample ?? post.files.original ?? post.preview_url);

    $effect(() => {
        const ulid = post.ulid;

        const unsubscribe = [
            subscribeEcho('public', channels.post(ulid), 'CommentPosted', (payload) => {
                // Комментарий может прийти дважды: событие по WS и тот же
                // комментарий в props после редиректа формы (Inertia). Дубль
                // ULID ломал `{#each … (comment.ulid)}` — `each_key_duplicate`.
                if (liveComments.some((item) => item.ulid === payload.comment_ulid)) {
                    return;
                }

                liveComments = [
                    ...liveComments,
                    {
                        ulid: payload.comment_ulid,
                        post_id: 0,
                        post_ulid: payload.post_ulid,
                        body: payload.body,
                        parent_ulid: payload.parent_ulid ?? null,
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

    function toggleFavorite(): void {
        const method = favorited ? 'delete' : 'post';

        router[method](`/posts/${post.ulid}/favorite`, {}, { preserveScroll: true });
        favorited = !favorited;
    }

    /** Назад по истории; если истории нет (открыли по прямой ссылке) — в список постов. */
    function goBack(): void {
        if (window.history.length > 1) {
            window.history.back();

            return;
        }

        router.visit('/posts');
    }

    function sendFlag(): void {
        flagForm.post(`/posts/${post.ulid}/flag`, {
            preserveScroll: true,
            onSuccess: () => flagForm.reset('reason'),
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
            <span class="text-muted-foreground">{$t('posts.favorites_count')}: {post.favorites_count}</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Button variant="outline" size="sm" type="button" onclick={goBack} data-test="post-back">
                <ArrowLeft class="mr-1 size-4" />
                {$t('common.back')}
            </Button>

            {#if can.edit}
                <Button variant="outline" size="sm" type="button" onclick={() => openModal('edit')}>
                    {$t('common.edit')}
                </Button>
            {/if}

            {#if can.vote}
                <VoteWidget postId={post.ulid} score={liveScore} myVote={post.my_vote ?? 0} />
            {/if}

            {#if can.favorite}
                <Button variant="outline" size="sm" onclick={toggleFavorite}>
                    {favorited ? $t('posts.unfavorite') : $t('posts.favorite')}
                </Button>
            {/if}

            {#if can.flag}
                <Dialog>
                    <DialogTrigger asChild>
                        {#snippet children(triggerProps)}
                            <Button variant="outline" size="sm" {...triggerProps}>
                                {$t('posts.flag')}
                            </Button>
                        {/snippet}
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>{$t('posts.flag')}</DialogTitle>
                        <DialogDescription>{$t('posts.flag_reason')}</DialogDescription>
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
                                {$t('posts.flag_send')}
                            </Button>
                        </div>
                    </DialogContent>
                </Dialog>
            {/if}
        </div>
    </header>

    <!-- Медиа: единый стандарт — высота не больше 80vh, ширина по пропорциям
         контента, по центру. Без принудительного 16:9: для «портретных» роликов
         он давал огромный чёрный бокс вокруг маленького видео. -->
    <div class="relative mx-auto flex max-w-4xl justify-center overflow-hidden rounded-lg border bg-black">
        {#if video}
            <!-- svelte-ignore a11y_media_has_caption -->
            <!-- Пользовательское медиа: субтитров у загруженных видео нет. -->
            <video
                src={media ?? undefined}
                poster={post.files.preview ?? post.files.frames?.[0] ?? undefined}
                controls
                loop
                playsinline
                preload="metadata"
                class="mx-auto block h-auto max-h-[80vh] w-auto max-w-full object-contain"
                data-slot="post-video"
            ></video>
        {:else if media !== null}
            <img
                src={media}
                alt=""
                class="mx-auto block h-auto max-h-[80vh] w-auto max-w-full object-contain"
                data-slot="post-image"
            />
        {/if}

        <NoteOverlay notes={notes} />
    </div>

    <dl class="grid gap-1 text-sm sm:grid-cols-2">
        {#if post.source}
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{$t('posts.source')}:</dt>
                <dd>
                    <a class="underline" href={post.source} rel="noreferrer noopener" target="_blank">
                        {post.source}
                    </a>
                </dd>
            </div>
        {/if}
        {#if post.file_size !== null}
            <div class="flex gap-2">
                <dt class="text-muted-foreground">{$t('posts.file_size')}:</dt>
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
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-base font-semibold">{$t('posts.notes')}</h2>

            {#if can.add_note}
                <Button
                    variant="outline"
                    size="sm"
                    data-test="notes-toggle"
                    aria-expanded={notesOpen}
                    onclick={() => (notesOpen = !notesOpen)}
                >
                    {$t(notes.length > 0 ? 'posts.manage_notes' : 'posts.add_notes')}
                </Button>
            {/if}
        </div>

        {#if notes.length > 0}
            <ul class="grid gap-1 text-sm">
                {#each notes as note (note.ulid)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">{note.type}</span> — {note.body ?? ''}
                    </li>
                {/each}
            </ul>
        {/if}

        {#if can.add_note && notesOpen}
            <div class="rounded-lg border p-3">
                <NoteEditor postUlid={post.ulid} imageUrl={media} />
            </div>
        {/if}
    </section>

    <section class="grid gap-3">
        <h2 class="text-base font-semibold">{$t('common.comments')}</h2>
        <CommentList
            comments={liveComments}
            currentUserId={page.props.auth?.user?.id ?? null}
            onEdited={(ulid, body) =>
                (liveComments = liveComments.map((item) =>
                    item.ulid === ulid ? { ...item, body, edited_at: new Date().toISOString() } : item,
                ))}
            onReply={(comment) =>
                (replyTo = { ulid: comment.ulid, authorName: comment.author?.name ?? '' })}
        />
        {#if can.comment}
            <CommentForm
                postUlid={post.ulid}
                disabled={false}
                {replyTo}
                onCancelReply={() => (replyTo = null)}
            />
        {/if}
    </section>

    {#if tagHistory.length > 0}
        <section class="grid gap-2">
            <h2 class="text-base font-semibold">{$t('posts.tag_history')}</h2>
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
            <h2 class="text-base font-semibold">{$t('posts.related_posts')}</h2>
            <PostGrid posts={relatedPosts} />
        </section>
    {/if}
</div>

{#if modal.name === 'edit'}
    <PostEditModal {post} can={{ edit: can.edit, delete: can.delete }} />
{/if}
