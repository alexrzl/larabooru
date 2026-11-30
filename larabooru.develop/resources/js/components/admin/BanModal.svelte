<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import { Input } from '@/components/ui/input';
    import { UserPicker } from '@/components/users';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /** Модальная форма бана пользователя (`/admin/bans?modal=create`). */
    const form = useForm({
        user_id: null as number | null,
        reason: '',
        expires_at: '',
    });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/admin/bans', { preserveScroll: true });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={$t('admin.ban_user')}
    subtitle={$t('admin.ban_form_hint')}
    size="sm"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={$t('admin.ban_user')}
    formId="ban-form"
    errors={form.errors}
>
    <form id="ban-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('common.admin_users')}
            for="ban-user"
            required
            error={form.errors.user_id}
        >
            <UserPicker
                bind:value={form.user_id}
                placeholder={$t('common.recipient_search_placeholder')}
            />
        </FormField>

        <FormField
            label={$t('common.reason')}
            for="ban-reason"
            error={form.errors.reason}
        >
            <Input
                id="ban-reason"
                bind:value={form.reason}
                disabled={form.processing}
            />
        </FormField>

        <FormField
            label={$t('admin.expires_at')}
            for="ban-expires"
            hint={$t('admin.expires_forever')}
            error={form.errors.expires_at}
        >
            <input
                id="ban-expires"
                type="datetime-local"
                bind:value={form.expires_at}
                disabled={form.processing}
                class="border-input h-11 rounded-md border bg-transparent px-3 text-sm"
            />
        </FormField>
    </form>
</EntityModal>
