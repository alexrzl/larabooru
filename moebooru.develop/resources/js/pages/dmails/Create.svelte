<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { UserPicker } from '@/components/users';
    import { t } from '@/stores/locale';

    /** Props — `Dmails/Create` (docs/props-contract.md; добавлена в AI-Фазе 7.10). */
    interface Props {
        can?: { create: boolean };
    }

    let { can = { create: true } }: Props = $props();

    const form = useForm({ to_id: null as number | null, subject: '', body: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/dmails');
    }
</script>

<AppHead title={$t('common.new_dmail')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="dmails-create">
    <h1 class="text-lg font-semibold">{$t('common.new_dmail')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="dmail-to">{$t('common.recipient')}</label>
        <!-- Выбор из списка с фильтром (`GET /users/search`), а не ручной ввод ID. -->
        <UserPicker
            bind:value={form.to_id}
            placeholder={$t('common.recipient_search_placeholder')}
        />
        <InputError message={form.errors.to_id} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="dmail-subject">{$t('common.subject')}</label>
        <Input id="dmail-subject" bind:value={form.subject} />
        <InputError message={form.errors.subject} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="dmail-body">{$t('common.message')}</label>
        <Textarea id="dmail-body" bind:value={form.body} rows={5} />
        <InputError message={form.errors.body} />
    </div>

    <div>
        <Button
            type="submit"
            loading={form.processing}
            disabled={!can.create || form.to_id === null || form.subject === '' || form.body === ''}
        >
            {$t('common.send_message')}
        </Button>
    </div>
</form>