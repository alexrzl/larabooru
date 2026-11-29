<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import EntityModal from '@/components/modals/EntityModal.svelte';
    import { FormField } from '@/components/forms';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { closeModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    /**
     * Модальная форма пула: создание со списка (`/pools?modal=create`)
     * и редактирование со страницы пула (`/pools/{ulid}?modal=edit`).
     * После сохранения сервер редиректит без query — окно закрывается само.
     */
    type Pool = {
        ulid: string;
        name: string;
        description: string | null;
        is_public: boolean;
    };

    let { mode, pool = null }: { mode: 'create' | 'edit'; pool?: Pool | null } =
        $props();

    // Окно монтируется заново на каждое открытие, поэтому стартовые значения
    // берём из props один раз (изменение `pool` при открытом окне не ожидается).
    // svelte-ignore state_referenced_locally
    const form = useForm({
        name: pool?.name ?? '',
        description: pool?.description ?? '',
        is_public: pool?.is_public ?? true,
    });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        if (mode === 'edit' && pool !== null) {
            form.patch(`/pools/${pool.ulid}`, { preserveScroll: true });

            return;
        }

        form.post('/pools', { preserveScroll: true });
    }
</script>

<EntityModal
    open={true}
    onclose={closeModal}
    title={mode === 'edit' ? $t('pools.pool_edit') : $t('pools.pool_new')}
    subtitle={$t('pools.pool_form_hint')}
    size="sm"
    processing={form.processing}
    dirty={form.isDirty}
    submitLabel={mode === 'edit' ? $t('common.save') : $t('common.create')}
    formId="pool-form"
    errors={form.errors}
>
    <form id="pool-form" class="grid gap-4" onsubmit={submit}>
        <FormField
            label={$t('common.name')}
            for="pool-name"
            required
            error={form.errors.name}
        >
            <Input
                id="pool-name"
                bind:value={form.name}
                disabled={form.processing}
                autocomplete="off"
            />
        </FormField>

        <FormField
            label={$t('common.description')}
            for="pool-description"
            hint={$t('pools.pool_description_hint')}
            error={form.errors.description}
        >
            <Textarea
                id="pool-description"
                bind:value={form.description}
                rows={4}
                disabled={form.processing}
            />
        </FormField>

        <label class="flex items-center gap-2 text-sm">
            <input
                type="checkbox"
                bind:checked={form.is_public}
                disabled={form.processing}
            />
            {$t('common.is_public')}
        </label>
    </form>
</EntityModal>
