<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /** Props — `Pools/Create` (docs/props-contract.md; добавлена в AI-Фазе 7.8). */
    interface Props {
        can?: { create: boolean };
    }

    let { can = { create: true } }: Props = $props();

    const form = useForm({ name: '', description: '', is_public: true });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/pools');
    }
</script>

<AppHead title={$t('common.pool_new')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="pools-create">
    <h1 class="text-lg font-semibold">{$t('common.pool_new')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="pool-name">{$t('common.name')}</label>
        <Input id="pool-name" bind:value={form.name} disabled={!can.create} />
        <InputError message={form.errors.name} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="pool-description">{$t('common.description')}</label>
        <Textarea id="pool-description" bind:value={form.description} rows={4} />
        <InputError message={form.errors.description} />
    </div>

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" bind:checked={form.is_public} />
        {$t('common.is_public')}
    </label>

    <div>
        <Button type="submit" loading={form.processing} disabled={form.name === ''}>
            {$t('common.create')}
        </Button>
    </div>
</form>