<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /**
     * Модальная форма темы форума: создание со списка (`/forum?modal=create`)
     * и редактирование со страницы темы (`/forum/{ulid}?modal=edit`).
     * Закрепление/закрытие отправляются только с правом модерации.
     */
    type Topic = {
        ulid: string;
        title: string;
        is_sticky: boolean;
        is_locked: boolean;
    };

    let {
        mode,
        topic = null,
        moderate = false,
    }: {
        mode: 'create' | 'edit';
        topic?: Topic | null;
        moderate?: boolean;
    } = $props();

    // svelte-ignore state_referenced_locally
    const form = useForm(
        untrack(() => ({
            title: topic?.title ?? '',
            body: '',
            is_sticky: topic?.is_sticky ?? false,
            is_locked: topic?.is_locked ?? false,
        })),
    );

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        if (mode === 'edit' && topic !== null) {
            form.transform((data) =>
                moderate
                    ? {
                          title: data.title,
                          is_sticky: data.is_sticky,
                          is_locked: data.is_locked,
                      }
                    : { title: data.title },
            ).patch(`/forum/${topic.ulid}`, { preserveScroll: true });

            return;
        }

        form.transform((data) => ({ title: data.title, body: data.body })).post(
            '/forum',
            {
                preserveScroll: true,
            },
        );
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={mode === 'edit' ? $t('common.edit') : $t('forum.forum_new_topic')}
    subtitle={$t('forum.topic_form_hint')}
    size="lg"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={mode === 'edit' ? $t('common.save') : $t('common.create')}
    formId="forum-topic-form"
    errors={form.errors}
>
    <form id="forum-topic-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('common.title')}
            for="topic-title"
            required
            error={form.errors.title}
        >
            <Input
                id="topic-title"
                bind:value={form.title}
                disabled={form.processing}
                autocomplete="off"
            />
        </FormField>

        {#if mode === 'create'}
            <FormField
                label={$t('common.message')}
                for="topic-body"
                required
                hint={$t('forum.topic_body_hint')}
                error={form.errors.body}
            >
                <Textarea
                    id="topic-body"
                    bind:value={form.body}
                    rows={8}
                    disabled={form.processing}
                />
            </FormField>
        {:else if moderate}
            <div class="grid gap-2">
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        bind:checked={form.is_sticky}
                        disabled={form.processing}
                    />
                    {$t('forum.forum_sticky')}
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        bind:checked={form.is_locked}
                        disabled={form.processing}
                    />
                    {$t('forum.forum_locked')}
                </label>
            </div>
        {/if}
    </form>
</EntityModal>
