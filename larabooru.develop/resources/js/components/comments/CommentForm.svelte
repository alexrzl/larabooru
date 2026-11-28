<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    let {
        postUlid,
        disabled = false,
        replyTo = null,
        onCancelReply,
    }: {
        /** ULID поста: маршрут `/posts/{post:ulid}/comments` (не числовой id). */
        postUlid: string;
        disabled?: boolean;
        /** Ответ на комментарий: ULID родителя и подпись автора для плашки. */
        replyTo?: { ulid: string; authorName: string } | null;
        onCancelReply?: () => void;
    } = $props();

    // `post_id` не нужен: пост приходит маршрутом (`/posts/{post}/comments`).
    const form = useForm({ body: '', parent_ulid: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.parent_ulid = replyTo?.ulid ?? '';

        form.post(`/posts/${postUlid}/comments`, {
            preserveScroll: true,
            onStart: () => toast.info($t('common.sending')),
            onSuccess: () => {
                toast.success($t('common.comment_sent_hint'));
                form.reset('body', 'parent_ulid');
                onCancelReply?.();
            },
        });
    }
</script>

<form class="grid gap-2" onsubmit={submit} data-slot="comment-form">
    {#if replyTo}
        <div
            class="bg-muted/40 text-muted-foreground flex items-center justify-between gap-2 rounded-md px-2 py-1 text-xs"
            data-slot="comment-reply-banner"
        >
            <span>
                {$t('common.comment_reply_to')}:
                <span class="text-foreground">{replyTo.authorName}</span>
            </span>
            <button
                type="button"
                class="hover:text-foreground underline-offset-2 hover:underline"
                onclick={onCancelReply}
            >
                {$t('common.comment_reply_cancel')}
            </button>
        </div>
    {/if}

    <Textarea
        bind:value={form.body}
        placeholder={$t('common.comment_placeholder')}
        {disabled}
        rows={3}
    />
    <InputError message={form.errors.body} />
    <InputError message={form.errors.parent_ulid} />
    <div>
        <Button
            type="submit"
            size="sm"
            loading={form.processing}
            disabled={disabled || form.body === ''}
        >
            {form.processing ? $t('common.sending') : $t('common.comment_add')}
        </Button>
    </div>
</form>
