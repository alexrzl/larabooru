<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';

    /**
     * Голосование за пост с оптимистичным UI (TZ_DEVELOPER.md 6.1, AI-Фаза 6).
     *
     * Правила сервера: свой пост — 422, повторный голос — 422, отзыв — DELETE.
     * Поэтому «нажатие на тот же голос» означает отзыв, а не повтор.
     * При ошибке UI откатывается к предыдущему состоянию.
     */
    interface Props {
        postId: string;
        score: number;
        myVote: number;
        disabled?: boolean;
        /** Сообщаем родителю актуальный счёт: он показывает то же число в блоке «Лайки». */
        onScoreChange?: (score: number) => void;
    }

    let {
        postId,
        score,
        myVote,
        disabled = false,
        onScoreChange,
    }: Props = $props();

    let liveScore = $state(untrack(() => score));
    let vote = $state(untrack(() => myVote));
    let pending = $state(false);

    // Внешние изменения (broadcast `PostScoreChanged`, перезагрузка props)
    // применяем, только когда props реально изменились. Раньше эффект зависел
    // ещё и от `pending`: после onSuccess он срабатывал с ещё старыми props и
    // затирал оптимистичный результат — счётчик «менялся только после F5».
    let seenScore = untrack(() => score);
    let seenVote = untrack(() => myVote);

    $effect(() => {
        const nextScore = score;
        const nextVote = myVote;

        if (nextScore === seenScore && nextVote === seenVote) {
            return;
        }

        seenScore = nextScore;
        seenVote = nextVote;

        if (!pending) {
            liveScore = nextScore;
            vote = nextVote;
        }
    });

    // Отдаём наружу только реальные изменения — без лишних вызовов на каждый
    // ререндер и без цикла «родитель обновил prop → мы сообщили то же число».
    let emittedScore = untrack(() => score);

    $effect(() => {
        if (liveScore === emittedScore) {
            return;
        }

        emittedScore = liveScore;
        onScoreChange?.(liveScore);
    });

    function submit(direction: 1 | -1): void {
        if (pending || disabled || postId === '') {
            return;
        }

        const before = { score: liveScore, vote };
        const removing = vote === direction;

        pending = true;
        liveScore = liveScore + (removing ? -direction : direction - vote);
        vote = removing ? 0 : direction;

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                pending = false;
            },
            onError: () => {
                liveScore = before.score;
                vote = before.vote;
                pending = false;
            },
            // 403/429/500 не вызывают onError — без этого кнопки навсегда
            // оставались `disabled`, а счётчик показывал несуществующий голос.
            onHttpException: () => {
                liveScore = before.score;
                vote = before.vote;
                pending = false;
            },
            // `onFinish` выполняется при любом исходе, включая отмену.
            onFinish: () => {
                pending = false;
            },
        };

        if (removing) {
            router.delete(`/posts/${postId}/vote`, options);

            return;
        }

        router.post(`/posts/${postId}/vote`, { score: direction }, options);
    }
</script>

<div class="flex items-center gap-2" data-slot="vote-widget">
    <Button
        variant={vote === 1 ? 'default' : 'outline'}
        size="sm"
        class="min-h-11 min-w-11"
        aria-pressed={vote === 1}
        aria-label={$t('posts.vote_up')}
        disabled={disabled || pending}
        onclick={() => submit(1)}
    >
        +
    </Button>

    <span
        class="min-w-8 text-center text-sm font-medium"
        data-slot="vote-score"
        aria-live="polite"
    >
        {liveScore}
    </span>

    <Button
        variant={vote === -1 ? 'default' : 'outline'}
        size="sm"
        class="min-h-11 min-w-11"
        aria-pressed={vote === -1}
        aria-label={$t('posts.vote_down')}
        disabled={disabled || pending}
        onclick={() => submit(-1)}
    >
        −
    </Button>

    {#if vote !== 0}
        <span class="text-muted-foreground text-xs">
            {$t('posts.vote_remove')}
        </span>
    {/if}
</div>
