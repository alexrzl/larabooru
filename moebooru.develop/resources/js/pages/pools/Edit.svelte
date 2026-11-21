<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /** Props — `Pools/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.8). */
    interface Props {
        pool: {
            ulid: string;
            name: string;
            description: string | null;
            post_count: number;
            is_public: boolean;
        };
        can: { update: boolean; delete: boolean };
    }

    let { pool, can }: Props = $props();

    const form = useForm(untrack(() => ({
        name: pool.name,
        description: pool.description ?? '',
        is_public: pool.is_public,
    })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.patch(`/pools/${pool.ulid}`);
    }

    function destroy(): void {
        form.delete(`/pools/${pool.ulid}`);
    }
</script>

<AppHead title={$t('common.edit')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="pools-edit">
    <h1 class="text-lg font-semibold">{$t('common.edit')}: {pool.name}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="pool-name-edit">{$t('common.name')}</label>
        <Input id="pool-name-edit" bind:value={form.name} disabled={!can.update} />
        <InputError message={form.errors.name} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="pool-description-edit">{$t('common.description')}</label>
        <Textarea id="pool-description-edit" bind:value={form.description} rows={4} />
        <InputError message={form.errors.description} />
    </div>

    <label class="flex items-center gap-2 text-sm">
        <input type="checkbox" bind:checked={form.is_public} disabled={!can.update} />
        {$t('common.is_public')}
    </label>

    <div class="flex items-center gap-3">
        <Button type="submit" loading={form.processing} disabled={!can.update}>
            {$t('common.save')}
        </Button>

        {#if can.delete}
            <Button type="button" variant="destructive" onclick={destroy} disabled={form.processing}>
                {$t('common.delete')}
            </Button>
        {/if}
    </div>
</form>