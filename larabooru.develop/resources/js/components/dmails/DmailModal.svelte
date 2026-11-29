<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { toast } from 'svelte-sonner';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { UserPicker } from '@/components/users';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /**
     * Модальная форма нового личного сообщения (`/dmails?modal=create`).
     * Получатель выбирается из списка (`GET /users/search`), а не вводится ID.
     */
    const form = useForm({
        to_id: null as number | null,
        subject: '',
        body: '',
    });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/dmails', {
            preserveScroll: true,
            onStart: () => toast.info($t('common.sending')),
            onSuccess: () => toast.success($t('common.message_sent_hint')),
        });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={$t('dmails.new_dmail')}
    subtitle={$t('dmails.dmail_form_hint')}
    size="md"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={$t('common.send_message')}
    formId="dmail-form"
    errors={form.errors}
>
    <form id="dmail-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('common.recipient')}
            for="dmail-to"
            required
            error={form.errors.to_id}
        >
            <UserPicker
                bind:value={form.to_id}
                placeholder={$t('common.recipient_search_placeholder')}
            />
        </FormField>

        <FormField
            label={$t('common.subject')}
            for="dmail-subject"
            required
            error={form.errors.subject}
        >
            <Input
                id="dmail-subject"
                bind:value={form.subject}
                disabled={form.processing}
            />
        </FormField>

        <FormField
            label={$t('common.message')}
            for="dmail-body"
            required
            error={form.errors.body}
        >
            <Textarea
                id="dmail-body"
                bind:value={form.body}
                rows={5}
                disabled={form.processing}
            />
        </FormField>
    </form>
</EntityModal>
