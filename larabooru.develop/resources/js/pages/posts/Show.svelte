<script lang="ts">
    import { Link, router, useForm, usePage } from '@inertiajs/svelte';
    import { tick, untrack } from 'svelte';
    import ArrowLeft from '@lucide/svelte/icons/arrow-left';
    import Heart from '@lucide/svelte/icons/heart';
    import Maximize2 from '@lucide/svelte/icons/maximize-2';
    import Minimize2 from '@lucide/svelte/icons/minimize-2';
    import Download from '@lucide/svelte/icons/download';
    import X from '@lucide/svelte/icons/x';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import {
        CommentForm,
        CommentList,
        type CommentItem,
    } from '@/components/comments';
    import { NoteEditor, NoteOverlay } from '@/components/notes';
    import { PostGrid, VoteWidget } from '@/components/posts';
    import { openModal, readModal } from '@/lib/modals';
    import { TagPill } from '@/components/tags';
    import { UserAvatar } from '@/components/users';
    import { dateTimeAttr, formatDateTime } from '@/lib/datetime';
    import { formatBytes } from '@/lib/format';
    import { isCanonicalPostAddress, postAbsoluteUrl } from '@/lib/post-url';
    import { relativeTime } from '@/lib/relative-time';
    import { tickingNow } from '@/lib/ticking-now.svelte';
    import PostEditModal from '@/components/posts/PostEditModal.svelte';
    import PostPoolRail from '@/components/posts/PostPoolRail.svelte';
    import TransferChildrenDialog from '@/components/posts/TransferChildrenDialog.svelte';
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
    import {
        Popover,
        PopoverContent,
        PopoverTrigger,
    } from '@/components/ui/popover';
    import { subscribeEcho } from '@/composables/useEcho';
    import { t } from '@/stores/locale';
    import { channels } from '@/types/events';
    import {
        isVideoPost,
        type NoteData,
        type PostCardData,
    } from '@/types/post';
    import type { TagCategory } from '@/types/tag';
    import type {
        RailKinship,
        RailPool,
        RailPoolChip,
    } from '@/types/post-rail';
    import { isRailHidden, setRailHidden } from '@/lib/rail-hidden';

    type TagWithCategory = {
        name: string;
        category: TagCategory;
        post_count: number;
    };

    /** Props — docs/props-contract.md, `Posts/Show` (10.3). */
    interface Props {
        post: {
            id: number;
            ulid: string;
            preview_url: string | null;
            sample_url: string | null;
            width: number | null;
            height: number | null;
            rating: string;
            score: number;
            is_favorited: boolean;
            downloads?: {
                full: { url: string; size: number; format: string } | null;
                png: { url: string; size: number } | null;
            };
            my_vote: number;
            file_ext: string | null;
            source: string | null;
            file_size: number | null;
            md5: string | null;
            parent_id: number | null;
            has_children: boolean;
            favorites_count: number;
            /** Скачивания файла поста (ADR-0025): только явное «Скачать». */
            downloads_count: number;
            frames_count: number;
            status: string;
            visibility: string;
            files: {
                original: string | null;
                preview: string | null;
                sample: string | null;
                original_jpg?: string | null;
                frames: string[];
            };
            /** Автор поста (UserResource). */
            user: {
                id: number;
                name: string;
                handle?: string | null;
                avatar_url?: string | null;
            } | null;
            tags: TagWithCategory[];
            created_at: string | null;
        };
        comments: CommentItem[];
        /** B1: постраничная выдача комментариев (первые 50 корней + их ответы). */
        commentsMeta: {
            total: number;
            has_more: boolean;
            next_cursor: string | null;
        };
        notes: NoteData[];
        relatedPosts: PostCardData[];
        tagHistory: {
            tags_before: string[];
            tags_after: string[];
            user: {
                id: number;
                name: string;
            } | null;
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
            transfer_children: boolean;
        };
        /** Переходы «предыдущий/следующий» в рамках текущего поиска. */
        neighbors?: {
            prev: { ulid: string; url: string } | null;
            next: { ulid: string; url: string } | null;
        };
        /** Подпись текущего поиска, например «Поиск: safe». */
        searchLabel?: string;
        /** Волна 9: окно пула (docs/design/pools/SPEC.md §6). */
        pool: RailPool | null;
        pools: RailPoolChip[];
        /** Родитель/дети/«ещё варианты». */
        kinship: RailKinship | null;
    }

    let {
        post,
        comments,
        commentsMeta,
        notes,
        relatedPosts,
        tagHistory,
        can,
        neighbors = { prev: null, next: null },
        searchLabel = '',
        pool,
        pools,
        kinship,
    }: Props = $props();

    const page = usePage();

    const locale = $derived(String(page.props.locale ?? 'ru'));
    const modal = $derived(readModal(page.url));
    /** «2 часа назад» пересчитывается раз в минуту, пока вкладка видима. */
    const clock = tickingNow();

    /** Подпись поста для `alt` и заголовка вкладки (отдельного ключа в словаре нет). */
    const postLabel = $derived(locale === 'en' ? 'Post' : 'Пост');
    /** Первые теги — компактная подпись медиа и вкладки. */
    const tagNames = $derived(
        post.tags
            .slice(0, 3)
            .map((tag) => tag.name.replace(/_/g, ' '))
            .join(', '),
    );
    const mediaAlt = $derived(
        tagNames === '' ? `${postLabel} #${post.id}` : tagNames,
    );
    const pageTitle = $derived(
        tagNames === ''
            ? `${postLabel} #${post.id}`
            : `${postLabel} #${post.id} — ${tagNames}`,
    );
    /**
     * Канонический адрес — только у публичного активного поста (D-1):
     * у `unlisted`/`private`/скрытого каноников не бывает, а индексировать
     * его нельзя (`noindex`).
     */
    const canonicalUrl = $derived(
        isCanonicalPostAddress(post) ? postAbsoluteUrl(post) : null,
    );
    const slowProcessingHint = $derived(
        locale === 'en'
            ? 'Processing takes longer than usual.'
            : 'Обработка занимает дольше обычного.',
    );
    const retryLabel = $derived(
        locale === 'en' ? 'Check again' : 'Проверить снова',
    );

    // Локальное состояние для real-time (события приходят по каналу `post.{ulid}`).
    // `untrack` — берём именно начальное значение props, дальше состояние живёт само.
    let liveComments = $state<CommentItem[]>(untrack(() => comments));
    let liveScore = $state(untrack(() => post.score));
    let favorited = $state(untrack(() => post.is_favorited));
    let favoritePending = $state(false);
    /** Опрос `pending`-поста: сколько попыток сделано и не пора ли сдаться. */
    let pollAttempts = $state(0);
    let pollExhausted = $state(false);
    /** Ручной перезапуск опроса после исчерпания попыток. */
    let pollRun = $state(0);
    /** Редактор заметок скрыт за кнопкой: по умолчанию панель не занимает место. */
    let notesOpen = $state(false);
    /** Ответ на комментарий: ULID родителя и подпись автора для плашки над формой. */
    let replyTo = $state<{ ulid: string; authorName: string } | null>(null);
    /** B1: курсор следующей страницы комментариев («Показать ещё»). */
    let nextCursor = $state<string | null>(
        untrack(() => commentsMeta.next_cursor),
    );
    let commentsLoading = $state(false);

    /**
     * Полоса пула скрыта («×» на полосе). Выбор помнится в localStorage
     * (`lib/rail-hidden.ts`); читаем его после монтирования, чтобы не
     * расходиться с серверным рендером.
     */
    let railHidden = $state(false);
    let transferOpen = $state(false);
    /** Модалка увеличенной версии: вписана в экран, клик — 1:1. */
    let downloadOpen = $state(false);
    let downloadZoomed = $state(false);
    let downloadNatural = $state<{ width: number; height: number } | null>(
        null,
    );
    let downloadScroll = $state<HTMLDivElement | null>(null);
    let dragState = $state<{
        x: number;
        y: number;
        left: number;
        top: number;
        moved: boolean;
    } | null>(null);
    let suppressDownloadClick = false;

    function toggleDownloadZoom(): void {
        downloadZoomed = !downloadZoomed;

        if (downloadZoomed) {
            void tick().then(() => {
                const element = downloadScroll;

                if (element !== null) {
                    element.scrollLeft =
                        (element.scrollWidth - element.clientWidth) / 2;
                    element.scrollTop =
                        (element.scrollHeight - element.clientHeight) / 2;
                }
            });
        } else if (downloadScroll !== null) {
            downloadScroll.scrollLeft = 0;
            downloadScroll.scrollTop = 0;
        }
    }

    function onDownloadPointerDown(event: PointerEvent): void {
        if (!downloadZoomed || downloadScroll === null) {
            return;
        }

        dragState = {
            x: event.clientX,
            y: event.clientY,
            left: downloadScroll.scrollLeft,
            top: downloadScroll.scrollTop,
            moved: false,
        };
        (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
    }

    function onDownloadPointerMove(event: PointerEvent): void {
        if (dragState === null || downloadScroll === null) {
            return;
        }

        const dx = event.clientX - dragState.x;
        const dy = event.clientY - dragState.y;

        if (Math.abs(dx) > 4 || Math.abs(dy) > 4) {
            dragState.moved = true;
            suppressDownloadClick = true;
        }

        downloadScroll.scrollLeft = dragState.left - dx;
        downloadScroll.scrollTop = dragState.top - dy;
    }

    function onDownloadPointerUp(): void {
        dragState = null;
    }

    function onDownloadImageClick(): void {
        if (suppressDownloadClick) {
            suppressDownloadClick = false;

            return;
        }

        toggleDownloadZoom();
    }

    $effect(() => {
        if (!downloadOpen) {
            downloadZoomed = false;
            dragState = null;
            suppressDownloadClick = false;
        }
    });

    $effect(() => {
        railHidden = isRailHidden();
    });

    const hasRail = $derived(pool !== null || kinship !== null);

    function hideRail(): void {
        railHidden = true;
        setRailHidden(true);
    }

    function showRail(): void {
        railHidden = false;
        setRailHidden(false);
    }

    /** Комментарии в хронологическом порядке: props, догруженные страницы и WS. */
    function byCreatedAt(a: CommentItem, b: CommentItem): number {
        const left = a.created_at ?? '';
        const right = b.created_at ?? '';

        return left === right
            ? a.ulid.localeCompare(b.ulid)
            : left.localeCompare(right);
    }

    /** Сколько ещё не загружено — для подписи кнопки. */
    const remainingComments = $derived(
        Math.max(0, commentsMeta.total - liveComments.length),
    );

    // `router.post` сохраняет состояние компонента (`preserveState: true`),
    // поэтому после редиректа формы `comments` в props новые, а `liveComments`
    // старые. WS-событие может не дойти (broadcast выключен в тестах, приватные
    // посты его не шлют) — синхронизируем список по ULID, не теряя комментарии,
    // которые уже пришли по WS или догружены кнопкой «Показать ещё».
    let knownComments = untrack(() =>
        comments.map((item) => item.ulid).join('|'),
    );

    $effect(() => {
        const next = comments;
        const signature = next.map((item) => item.ulid).join('|');

        if (signature === knownComments) {
            return;
        }

        knownComments = signature;

        const propUlids = new Set(next.map((item) => item.ulid));

        // Props — источник истины для своей страницы; WS-добавления и уже
        // догруженные страницы дописываем, сохраняя хронологию.
        liveComments = [
            ...next,
            ...liveComments.filter((item) => !propUlids.has(item.ulid)),
        ].sort(byCreatedAt);
    });

    /**
     * «Показать ещё»: следующая страница комментариев по курсору.
     *
     * Отдельный JSON-запрос, а не Inertia-перезагрузка: список нужно дополнить,
     * не теряя прокрутку и комментарии, пришедшие по WS.
     */
    async function loadMoreComments(): Promise<void> {
        if (nextCursor === null || commentsLoading) {
            return;
        }

        commentsLoading = true;

        try {
            const response = await fetch(
                `/posts/${post.ulid}/comments?cursor=${encodeURIComponent(nextCursor)}`,
                { headers: { Accept: 'application/json' } },
            );

            if (!response.ok) {
                return;
            }

            const payload = (await response.json()) as {
                data?: CommentItem[];
                meta?: { next_cursor?: string | null };
            };

            const known = new Set(liveComments.map((item) => item.ulid));
            const incoming = (payload.data ?? []).filter(
                (item) => !known.has(item.ulid),
            );

            liveComments = [...liveComments, ...incoming].sort(byCreatedAt);
            nextCursor = payload.meta?.next_cursor ?? null;
        } catch {
            // Сеть недоступна — кнопка остаётся, пользователь повторит.
        } finally {
            commentsLoading = false;
        }
    }

    const video = $derived(isVideoPost(post));
    const media = $derived(
        post.files.sample ?? post.files.original ?? post.preview_url,
    );
    /** Постер для рисования заметок: у видео `sample` — webm/mp4, `<img>` его не покажет. */
    const notePoster = $derived(
        post.files.preview ?? post.preview_url ?? post.files.sample,
    );
    /** `$derived` не даёт partial reload'ам перезапускать опрос: статус тот же. */
    const isPending = $derived(post.status === 'pending');

    $effect(() => {
        const ulid = post.ulid;

        const unsubscribe = [
            subscribeEcho(
                'public',
                channels.post(ulid),
                'CommentPosted',
                (payload) => {
                    // Комментарий может прийти дважды: событие по WS и тот же
                    // комментарий в props после редиректа формы (Inertia). Дубль
                    // ULID ломал `{#each … (comment.ulid)}` — `each_key_duplicate`.
                    // `untrack` — чтение `liveComments` не должно попадать в
                    // зависимости `$effect`, иначе подписка пересоздавалась бы
                    // при каждом изменении комментариев.
                    const isDuplicate = untrack(() =>
                        liveComments.some(
                            (item) => item.ulid === payload.comment_ulid,
                        ),
                    );

                    if (isDuplicate) {
                        return;
                    }

                    liveComments = untrack(() => [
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
                    ]);
                },
            ),
            subscribeEcho(
                'public',
                channels.post(ulid),
                'PostScoreChanged',
                (payload) => {
                    liveScore = payload.new_score;
                },
            ),
            // Заметки и статус приходят без геометрии/полного поста — обновляем props.
            subscribeEcho('public', channels.post(ulid), 'NoteUpdated', () =>
                router.reload({ only: ['notes'] }),
            ),
            subscribeEcho(
                'public',
                channels.post(ulid),
                'PostStatusChanged',
                () => router.reload({ only: ['post'] }),
            ),
        ];

        return () => unsubscribe.forEach((stop) => stop());
    });

    // Пока пост обрабатывается, подстраховываемся опросом: если WS-событие
    // не дошло (обрыв сокета, вкладка проснулась позже), props всё равно обновятся.
    // Интервал растёт 3 → 10 → 30 с, попытки ограничены, скрытая вкладка
    // не опрашивается (иначе десятки запросов в фоне).
    const POLL_MAX_ATTEMPTS = 20;
    const POLL_SLOW_AFTER = 5;

    function pollDelay(attempt: number): number {
        if (attempt < 3) {
            return 3000;
        }

        if (attempt < 8) {
            return 10000;
        }

        return 30000;
    }

    $effect(() => {
        // Читаем, чтобы ручной перезапуск пересоздал эффект.
        void pollRun;

        if (!isPending) {
            pollAttempts = 0;
            pollExhausted = false;

            return;
        }

        let timer: ReturnType<typeof setTimeout> | null = null;
        let cancelled = false;

        function clearTimer(): void {
            if (timer !== null) {
                clearTimeout(timer);
                timer = null;
            }
        }

        function schedule(): void {
            if (cancelled || document.hidden || pollExhausted) {
                return;
            }

            // `untrack` — изменение счётчика не должно перезапускать эффект.
            timer = setTimeout(
                fire,
                untrack(() => pollDelay(pollAttempts)),
            );
        }

        function fire(): void {
            timer = null;

            // Скрытая вкладка не тратит попытки: продолжим по visibilitychange.
            if (cancelled || document.hidden) {
                return;
            }

            pollAttempts += 1;

            if (pollAttempts >= POLL_MAX_ATTEMPTS) {
                pollExhausted = true;

                return;
            }

            router.reload({ only: ['post'] });
            schedule();
        }

        function onVisibilityChange(): void {
            if (cancelled) {
                return;
            }

            if (document.hidden) {
                clearTimer();

                return;
            }

            if (timer === null) {
                schedule();
            }
        }

        document.addEventListener('visibilitychange', onVisibilityChange);
        schedule();

        return () => {
            cancelled = true;
            clearTimer();
            document.removeEventListener(
                'visibilitychange',
                onVisibilityChange,
            );
        };
    });

    const flagForm = useForm({ reason: '' });

    /** `VoteWidget` — источник счёта; блок «Лайки» показывает то же число. */
    function handleScoreChange(value: number): void {
        liveScore = value;
    }

    /**
     * Волна 13: `?download=1` — медиа-эндпоинт отдаёт файл вложением
     * (`Content-Disposition: attachment`), а не открывает его в браузере.
     * URL уже содержит `?v=<размер>`, поэтому разделитель выбираем по факту.
     */
    function withDownload(url: string): string {
        return `${url}${url.includes('?') ? '&' : '?'}download=1`;
    }

    function toggleFavorite(): void {
        if (favoritePending) {
            return;
        }

        const wasFavorited = favorited;

        favoritePending = true;
        favorited = !wasFavorited;

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                favoritePending = false;
            },
            onError: () => {
                favorited = wasFavorited;
                favoritePending = false;
            },
            onHttpException: () => {
                favorited = wasFavorited;
                favoritePending = false;
            },
            onFinish: () => {
                favoritePending = false;
            },
        };

        if (wasFavorited) {
            router.delete(`/posts/${post.ulid}/favorite`, options);
        } else {
            router.post(`/posts/${post.ulid}/favorite`, {}, options);
        }
    }

    /** После лимита попыток опрос остановлен — даём запустить его заново. */
    function retryPostPolling(): void {
        pollAttempts = 0;
        pollExhausted = false;
        pollRun += 1;
        router.reload({ only: ['post'] });
    }

    /** Назад по истории; если истории нет (открыли по прямой ссылке) — в список постов. */
    function goBack(): void {
        // Возврат к списку, с которого пришли (с сохранённым поиском).
        let target: string | null = null;

        try {
            target = sessionStorage.getItem('posts:return');
        } catch {
            target = null;
        }

        if (
            target !== null &&
            target.startsWith('/posts') &&
            !target.startsWith('/posts/')
        ) {
            router.visit(target);

            return;
        }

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

<!-- Полный список тегов поста: один сниппет для поповера (≥md) и диалога (<md). -->
{#snippet allTags()}
    <div class="flex flex-wrap gap-1">
        {#each post.tags as tag (tag.name)}
            <TagPill
                name={tag.name}
                category={tag.category}
                href={`/posts?tags=${tag.name}`}
            />
        {/each}
    </div>
{/snippet}

<AppHead
    title={pageTitle}
    canonical={canonicalUrl}
    noindex={canonicalUrl === null}
/>

<h1 class="sr-only">{pageTitle}</h1>

<div class="flex flex-col gap-6" data-page="posts-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <TagPill name={post.rating} category="meta" />
            <span class="text-muted-foreground">
                {$t('common.status')}: {post.status}
            </span>
            <span class="text-muted-foreground">
                {$t('common.created_at')}:
                <time datetime={dateTimeAttr(post.created_at)}>
                    {formatDateTime(post.created_at) || '—'}
                </time>
            </span>
            <span class="text-muted-foreground">
                {$t('posts.favorites_count')}: {post.favorites_count}
            </span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <Button
                variant="outline"
                size="sm"
                type="button"
                onclick={goBack}
                data-test="post-back"
            >
                <ArrowLeft class="mr-1 size-4" />
                {$t('common.back')}
            </Button>

            {#if can.vote}
                <VoteWidget
                    postId={post.ulid}
                    score={liveScore}
                    myVote={post.my_vote ?? 0}
                    onScoreChange={handleScoreChange}
                />
            {/if}
        </div>
    </header>

    {#if post.status === 'pending'}
        <div
            class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-4 py-3 text-sm"
            role="status"
            data-slot="post-processing"
        >
            <span class="font-medium">{$t('posts.processing_title')}</span>
            <span class="text-muted-foreground">
                — {$t('posts.processing_hint')}
            </span>
            {#if pollAttempts >= POLL_SLOW_AFTER}
                <p
                    class="text-muted-foreground mt-2"
                    data-slot="post-processing-slow"
                >
                    {slowProcessingHint}
                </p>
            {/if}
            {#if pollExhausted}
                <Button
                    variant="outline"
                    size="sm"
                    type="button"
                    class="mt-2"
                    onclick={retryPostPolling}
                    data-test="post-processing-retry"
                >
                    {retryLabel}
                </Button>
            {/if}
        </div>
    {/if}

    <!-- Волна 9: полоса пула и родственных постов — над медиа, как в Danbooru. -->
    <PostPoolRail
        {pool}
        {pools}
        {kinship}
        hidden={railHidden}
        onhide={hideRail}
    />

    <!-- Возврат полосы на её же месте: пункт в «Опциях» ниже медиа не виден
         без прокрутки (замечание владельца 2026-12-02). -->
    {#if railHidden && hasRail}
        <div
            class="text-muted-foreground flex flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed px-3 py-2 text-xs"
            data-slot="post-rail-restore"
        >
            <span role="status">{$t('posts.rail_hidden_hint')}</span>
            <button
                type="button"
                class="text-primary text-xs hover:underline"
                data-test="rail-restore"
                onclick={showRail}
            >
                {$t('posts.rail_show')}
            </button>
        </div>
    {/if}

    <!-- Медиа: единый стандарт — высота не больше 80vh, ширина по пропорциям
         контента, по центру. Без принудительного 16:9: для «портретных» роликов
         он давал огромный чёрный бокс вокруг маленького видео.
         `w-fit` обнимает именно отрисованный бокс картинки/видео (с учётом
         `max-height`/`object-contain`), поэтому оверлей заметок не уезжает
         на всю ширину контейнера. -->
    <div class="mx-auto flex max-w-4xl justify-center">
        <div
            class="relative w-fit max-w-full overflow-hidden rounded-lg border bg-black"
        >
            {#if video}
                <!-- svelte-ignore a11y_media_has_caption -->
                <!-- Пользовательское медиа: субтитров у загруженных видео нет. -->
                <video
                    src={media ?? undefined}
                    poster={post.files.preview ??
                        post.files.frames?.[0] ??
                        undefined}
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
                    alt={mediaAlt}
                    class="mx-auto block h-auto max-h-[80vh] w-auto max-w-full object-contain"
                    data-slot="post-image"
                />
            {/if}

            <NoteOverlay {notes} />
        </div>
    </div>

    {#if can.favorite || post.downloads?.full}
        <div class="flex items-center justify-between gap-2">
            {#if can.favorite}
                <Button
                    variant="outline"
                    size="icon"
                    class="size-11 cursor-pointer"
                    data-test="post-favorite"
                    aria-pressed={favorited}
                    aria-label={$t(
                        favorited ? 'posts.unfavorite' : 'posts.favorite',
                    )}
                    disabled={favoritePending}
                    onclick={toggleFavorite}
                >
                    <!-- Иконка вместо «♥/♡»: текстовый символ зависел от шрифта/эмодзи-набора. -->
                    <Heart
                        class="size-5"
                        fill={favorited ? 'currentColor' : 'none'}
                        aria-hidden="true"
                    />
                </Button>
            {/if}

            {#if post.downloads?.full}
                <Button
                    variant="outline"
                    size="icon"
                    class="ml-auto size-11 cursor-pointer"
                    data-test="download-full-icon"
                    aria-label={$t('posts.show_full')}
                    title={$t('posts.show_full')}
                    onclick={() => (downloadOpen = true)}
                >
                    <Maximize2 class="size-5" aria-hidden="true" />
                </Button>
            {/if}
        </div>
    {/if}

    <nav
        class="flex items-center justify-between gap-3 rounded-lg border px-4 py-2 text-sm"
        data-slot="post-neighbors"
    >
        {#if neighbors.prev}
            <Link href={neighbors.prev.url} data-test="post-prev">
                ‹ {$t('posts.previous')}
            </Link>
        {:else}
            <span class="text-muted-foreground">
                ‹ {$t('posts.previous')}
            </span>
        {/if}

        <span class="text-muted-foreground text-xs">{searchLabel}</span>

        {#if neighbors.next}
            <Link href={neighbors.next.url} data-test="post-next">
                {$t('posts.next')} ›
            </Link>
        {:else}
            <span class="text-muted-foreground">
                {$t('posts.next')} ›
            </span>
        {/if}
    </nav>

    <section class="grid gap-2" data-slot="post-info">
        <div class="flex flex-wrap items-center gap-2">
            <UserAvatar
                name={post.user?.name ?? '?'}
                src={post.user?.avatar_url ?? null}
                size="sm"
            />
            <span class="text-sm font-medium">
                {post.user?.name ?? $t('common.anonymous')}
            </span>
            {#if post.user?.handle}
                <span class="text-muted-foreground text-sm">
                    @{post.user.handle}
                </span>
            {/if}
            <span class="text-muted-foreground text-sm">
                · {relativeTime(post.created_at, locale, clock.now)}
            </span>
        </div>

        <dl class="grid gap-1 text-sm" data-slot="post-meta">
            <div class="flex gap-2">
                <dt class="text-muted-foreground min-w-28">
                    {$t('posts.id')}:
                </dt>
                <dd>{post.id}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="text-muted-foreground min-w-28">
                    {$t('common.author')}:
                </dt>
                <dd>
                    {post.user?.name ?? $t('common.anonymous')}
                    {#if post.user?.handle}<span class="text-muted-foreground">
                            (@{post.user.handle})
                        </span>{/if},
                    {relativeTime(post.created_at, locale, clock.now)}
                </dd>
            </div>
            <div class="flex gap-2">
                <dt class="text-muted-foreground min-w-28">
                    {$t('posts.size')}:
                </dt>
                <dd>
                    {post.width ?? '—'}×{post.height ?? '—'} · {formatBytes(
                        post.file_size,
                    )}
                </dd>
            </div>
            {#if post.source}
                <div class="flex gap-2">
                    <dt class="text-muted-foreground min-w-28">
                        {$t('posts.source')}:
                    </dt>
                    <dd class="truncate">
                        <a
                            class="underline"
                            href={post.source}
                            rel="noreferrer noopener"
                            target="_blank"
                        >
                            {post.source}
                        </a>
                    </dd>
                </div>
            {/if}
            <div class="flex gap-2">
                <dt class="text-muted-foreground min-w-28">
                    {$t('posts.rating')}:
                </dt>
                <dd>{post.rating}</dd>
            </div>
            <div class="flex gap-2">
                <dt class="text-muted-foreground min-w-28">
                    {$t('posts.likes')}:
                </dt>
                <dd>{liveScore}</dd>
            </div>
            {#if post.downloads_count > 0}
                <!-- ADR-0025: счётчик растёт только на явное «Скачать»; при нуле
                     строки нет, чтобы не засорять блок информации. -->
                <div class="flex gap-2" data-slot="post-downloads">
                    <dt class="text-muted-foreground min-w-28">
                        {$t('posts.downloads')}:
                    </dt>
                    <dd>{post.downloads_count}</dd>
                </div>
            {/if}

            {#if post.tags.length > 0}
                <div class="flex gap-2" data-slot="post-tags-info">
                    <dt class="text-muted-foreground min-w-28">
                        {$t('common.tags')}:
                    </dt>
                    <dd class="flex flex-wrap items-center gap-1">
                        {#each post.tags.slice(0, 4) as tag (tag.name)}
                            <a
                                class="text-primary hover:underline"
                                href={`/posts?tags=${tag.name}`}
                            >
                                {tag.name.replace(/_/g, ' ')}
                            </a>
                        {/each}

                        {#if post.tags.length > 4}
                            <!-- ≥md: поповер рядом со ссылкой (решение владельца
                                 2026-12-02), <md: прежняя модалка снизу — на
                                 телефоне длинный список тегов удобнее в листе. -->
                            <span class="hidden md:inline-flex">
                                <Popover>
                                    <PopoverTrigger asChild>
                                        {#snippet children(triggerProps)}
                                            <button
                                                type="button"
                                                class="text-muted-foreground text-xs underline-offset-2 hover:underline"
                                                data-test="post-tags-all"
                                                {...triggerProps}
                                            >
                                                {$t('posts.all_tags', {
                                                    count: post.tags.length,
                                                })}
                                            </button>
                                        {/snippet}
                                    </PopoverTrigger>
                                    <PopoverContent
                                        data-test="post-tags-popover"
                                    >
                                        {@render allTags()}
                                    </PopoverContent>
                                </Popover>
                            </span>

                            <span class="md:hidden">
                                <Dialog>
                                    <DialogTrigger asChild>
                                        {#snippet children(triggerProps)}
                                            <button
                                                type="button"
                                                class="text-muted-foreground text-xs underline-offset-2 hover:underline"
                                                data-test="post-tags-all-mobile"
                                                {...triggerProps}
                                            >
                                                {$t('posts.all_tags', {
                                                    count: post.tags.length,
                                                })}
                                            </button>
                                        {/snippet}
                                    </DialogTrigger>
                                    <DialogContent class="sm:max-w-[520px]">
                                        <DialogTitle>
                                            {$t('common.tags')}
                                        </DialogTitle>
                                        {@render allTags()}
                                    </DialogContent>
                                </Dialog>
                            </span>
                        {/if}
                    </dd>
                </div>
            {/if}
        </dl>
    </section>

    <!--
        Кнопки/ссылки — по ширине текста, а не всей колонки (grid-элементы
        растягивались на всю ячейку, и клик/ховер срабатывал в пустом месте).
    -->
    <section class="flex flex-col items-start gap-1" data-slot="post-options">
        <h2 class="text-base font-semibold">{$t('posts.options')}</h2>

        {#if can.edit}
            <button
                type="button"
                class="cursor-pointer text-left text-sm text-primary hover:underline"
                onclick={() => openModal('edit')}
            >
                {$t('common.edit')}
            </button>
        {/if}

        {#if can.transfer_children}
            <button
                type="button"
                class="cursor-pointer text-left text-sm text-primary hover:underline"
                data-test="transfer-children"
                onclick={() => (transferOpen = true)}
            >
                {$t('posts.transfer_children')}
            </button>
        {/if}

        {#if post.downloads?.full}
            <button
                type="button"
                class="cursor-pointer text-left text-sm text-primary hover:underline"
                data-test="download-full"
                onclick={() => (downloadOpen = true)}
            >
                {$t('posts.download_full')} ({formatBytes(
                    post.downloads.full.size,
                )}
                {post.downloads.full.format.toUpperCase()})
            </button>
        {/if}

        {#if post.downloads?.png}
            <a
                class="cursor-pointer text-sm text-primary hover:underline"
                href={withDownload(post.downloads.png.url)}
                data-test="download-png"
            >
                {$t('posts.download_png')} ({formatBytes(
                    post.downloads.png.size,
                )})
            </a>
        {/if}

        {#if can.flag}
            <Dialog>
                <DialogTrigger asChild>
                    {#snippet children(triggerProps)}
                        <button
                            type="button"
                            class="cursor-pointer text-left text-sm text-destructive hover:underline"
                            {...triggerProps}
                        >
                            {$t('posts.flag')}
                        </button>
                    {/snippet}
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>{$t('posts.flag')}</DialogTitle>
                    <DialogDescription>
                        {$t('posts.flag_reason')}
                    </DialogDescription>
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
                        <Button
                            loading={flagForm.processing}
                            onclick={sendFlag}
                        >
                            {$t('posts.flag_send')}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        {/if}

        {#if can.add_note}
            <button
                type="button"
                class="cursor-pointer text-left text-sm text-primary hover:underline"
                data-test="notes-option"
                onclick={() => (notesOpen = !notesOpen)}
            >
                {$t(
                    notes.length > 0 ? 'posts.manage_notes' : 'posts.add_notes',
                )}
            </button>
        {/if}
    </section>

    <section class="grid gap-3">
        <h2 class="text-base font-semibold">{$t('posts.notes')}</h2>

        {#if notes.length > 0}
            <ul class="grid gap-1 text-sm">
                {#each notes as note (note.ulid)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">{note.type}</span> — {note.body ??
                            ''}
                    </li>
                {/each}
            </ul>
        {/if}

        {#if can.add_note && notesOpen}
            <div class="rounded-lg border p-3">
                <NoteEditor postUlid={post.ulid} imageUrl={notePoster} />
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
                    item.ulid === ulid
                        ? { ...item, body, edited_at: new Date().toISOString() }
                        : item,
                ))}
            onReply={(comment) =>
                (replyTo = {
                    ulid: comment.ulid,
                    authorName: comment.author?.name ?? '',
                })}
        />
        {#if nextCursor !== null}
            <div>
                <Button
                    variant="outline"
                    type="button"
                    loading={commentsLoading}
                    onclick={loadMoreComments}
                    data-test="comments-more"
                >
                    {$t('common.show_more')}
                    {#if remainingComments > 0}
                        <span class="text-muted-foreground">
                            ({remainingComments})
                        </span>
                    {/if}
                </Button>
            </div>
        {/if}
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
                {#each tagHistory as entry (entry.created_at + '|' + (entry.user?.id ?? 'guest') + '|' + entry.tags_after.join(','))}
                    <li class="text-muted-foreground">
                        {entry.user?.name ?? '—'} ·
                        <time datetime={dateTimeAttr(entry.created_at)}>
                            {formatDateTime(entry.created_at)}
                        </time>:
                        {entry.tags_before.join(' ')} → {entry.tags_after.join(
                            ' ',
                        )}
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
    <PostEditModal
        {post}
        can={{ edit: can.edit, delete: can.delete }}
        childCount={kinship?.children_total ?? 0}
        children={kinship?.children ?? []}
        {pools}
    />
{/if}

<TransferChildrenDialog
    open={transferOpen}
    postUlid={post.ulid}
    children={kinship?.children ?? []}
    childCount={kinship?.children_total ?? 0}
    oncancel={() => (transferOpen = false)}
/>

{#if post.downloads?.full}
    <Dialog bind:open={downloadOpen}>
        <DialogContent
            class="h-[100dvh] w-screen max-w-none min-w-0 gap-0 overflow-hidden rounded-none border-0 bg-black/95 p-0"
            showClose={false}
        >
            <div class="flex h-full min-h-0 min-w-0 flex-col">
                <header
                    class="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-white/10 px-4"
                >
                    <div class="min-w-0">
                        <DialogTitle
                            class="truncate text-sm font-medium text-white"
                        >
                            {$t('posts.download_full')}
                        </DialogTitle>
                        <DialogDescription
                            class="hidden truncate text-xs text-white/55 sm:block"
                        >
                            {$t('posts.download_full_hint')}
                        </DialogDescription>
                    </div>

                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            class="inline-flex size-9 items-center justify-center rounded-md text-white/75 transition-colors hover:bg-white/10 hover:text-white"
                            title={downloadZoomed
                                ? $t('posts.download_zoom_out')
                                : $t('posts.download_zoom_in')}
                            aria-label={downloadZoomed
                                ? $t('posts.download_zoom_out')
                                : $t('posts.download_zoom_in')}
                            data-test="download-full-zoom"
                            onclick={toggleDownloadZoom}
                        >
                            {#if downloadZoomed}
                                <Minimize2 class="size-4" />
                            {:else}
                                <Maximize2 class="size-4" />
                            {/if}
                        </button>

                        <a
                            class="inline-flex h-9 items-center gap-2 rounded-md px-2.5 text-sm font-medium text-white/75 transition-colors hover:bg-white/10 hover:text-white"
                            href={withDownload(post.downloads.full.url)}
                            data-test="download-full-file"
                        >
                            <Download class="size-4" />
                            <span class="hidden sm:inline">
                                {$t('posts.download_file')}
                            </span>
                        </a>

                        <button
                            type="button"
                            class="inline-flex size-9 items-center justify-center rounded-md text-white/75 transition-colors hover:bg-white/10 hover:text-white focus:ring-2 focus:ring-white/40 focus:outline-none"
                            aria-label={$t('common.close')}
                            data-test="dialog-close"
                            onclick={() => (downloadOpen = false)}
                        >
                            <X class="size-4" />
                        </button>
                    </div>
                </header>

                <div
                    bind:this={downloadScroll}
                    class="min-h-0 min-w-0 flex-1 overflow-auto bg-black/60 p-4"
                    class:cursor-grabbing={dragState !== null}
                    data-test="download-full-viewport"
                >
                    <!-- Fancybox-сценарий: сначала object-contain по экрану,
                         клик по лупе — natural size (1:1), большое изображение
                         прокручивается и перетаскивается. Кнопка нужна для
                         клавиатуры (Enter/Space), картинка — её содержимое. -->
                    <button
                        type="button"
                        class="m-auto block cursor-zoom-in border-0 bg-transparent p-0"
                        class:cursor-zoom-out={downloadZoomed}
                        aria-label={downloadZoomed
                            ? $t('posts.download_zoom_out')
                            : $t('posts.download_zoom_in')}
                        data-test="download-full-toggle"
                        onclick={onDownloadImageClick}
                        onpointerdown={onDownloadPointerDown}
                        onpointermove={onDownloadPointerMove}
                        onpointerup={onDownloadPointerUp}
                        onpointercancel={onDownloadPointerUp}
                    >
                        <img
                            src={post.downloads.full.url}
                            alt=""
                            draggable="false"
                            class={downloadZoomed
                                ? 'block max-h-none max-w-none select-none'
                                : 'block max-h-[calc(100dvh-8rem)] max-w-[calc(100vw-2rem)] object-contain select-none'}
                            data-test="download-full-image"
                            data-zoomed={downloadZoomed}
                            onload={(event) => {
                                const image =
                                    event.currentTarget as HTMLImageElement;
                                downloadNatural = {
                                    width: image.naturalWidth,
                                    height: image.naturalHeight,
                                };
                            }}
                        />
                    </button>
                </div>

                <footer
                    class="flex h-10 shrink-0 items-center justify-between gap-3 border-t border-white/10 px-4 text-xs text-white/55"
                >
                    <span>1 / 1</span>
                    <span class="tabular-nums">
                        {#if downloadNatural}
                            {downloadNatural.width} × {downloadNatural.height}
                            ·
                        {/if}
                        {downloadZoomed ? '100%' : 'Fit'}
                    </span>
                    <span class="hidden sm:inline">
                        {$t('posts.download_zoom_hint')}
                    </span>
                </footer>
            </div>
        </DialogContent>
    </Dialog>
{/if}
