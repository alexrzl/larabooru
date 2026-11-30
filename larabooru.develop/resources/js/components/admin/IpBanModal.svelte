<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import { Input } from '@/components/ui/input';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /** Модальная форма IP-бана (`/admin/ip-bans?modal=create`). */
    const form = useForm({ ip_addr: '', reason: '', expires_at: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/admin/ip-bans', { preserveScroll: true });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={$t('common.admin_ip_bans')}
    subtitle={$t('admin.ip_ban_form_hint')}
    size="sm"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={$t('admin.ban_user')}
    formId="ip-ban-form"
    errors={form.errors}
>
    <form id="ip-ban-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('admin.ip_addr')}
            for="ip-ban-addr"
            required
            error={form.errors.ip_addr}
        >
            <Input
                id="ip-ban-addr"
                bind:value={form.ip_addr}
                placeholder="203.0.113.10"
                class="font-mono"
                disabled={form.processing}
            />
        </FormField>

        <FormField
            label={$t('common.reason')}
            for="ip-ban-reason"
            error={form.errors.reason}
        >
            <Input
                id="ip-ban-reason"
                bind:value={form.reason}
                disabled={form.processing}
            />
        </FormField>

        <FormField
            label={$t('admin.expires_at')}
            for="ip-ban-expires"
            hint={$t('admin.expires_forever')}
            error={form.errors.expires_at}
        >
            <input
                id="ip-ban-expires"
                type="datetime-local"
                bind:value={form.expires_at}
                disabled={form.processing}
                class="border-input h-11 rounded-md border bg-transparent px-3 text-sm"
            />
        </FormField>
    </form>
</EntityModal>
