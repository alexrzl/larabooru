<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    let {
        postUlid,
        disabled = false,
    }: {
        /** ULID поста: маршрут `/posts/{post:ulid}/comments` (не числовой id). */
        postUlid: string;
        disabled?: boolean;
    } = $props();

    // `post_id` не нужен: пост приходит маршрутом (`/posts/{post}/comments`).
    const form = useForm({ body: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post(`/posts/${postUlid}/comments`, {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    }
</script>

<form class="grid gap-2" onsubmit={submit} data-slot="comment-form">
    <Textarea
        bind:value={form.body}
        placeholder={$t('common.comment_placeholder')}
        disabled={disabled}
        rows={3}
    />
    <InputError message={form.errors.body} />
    <div>
        <Button type="submit" size="sm" loading={form.processing} disabled={disabled || form.body === ''}>
            {$t('common.comment_add')}
        </Button>
    </div>
</form>
