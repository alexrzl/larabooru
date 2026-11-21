<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /** Props — `Forum/Edit` (docs/props-contract.md; добавлена в AI-Фазе 7.7). */
    interface Props {
        topic: {
            ulid: string;
            title: string;
            is_sticky: boolean;
            is_locked: boolean;
        };
        can: { update: boolean; moderate: boolean };
    }

    let { topic, can }: Props = $props();

    const form = useForm(untrack(() => ({
        title: topic.title,
        is_sticky: topic.is_sticky,
        is_locked: topic.is_locked,
    })));

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        // Закрепление/закрытие отправляем только с правом модерации.
        form.transform((data) =>
            can.moderate ? data : { title: data.title },
        ).patch(`/forum/${topic.ulid}`);
    }
</script>

<AppHead title={$t('common.edit')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="forum-edit">
    <h1 class="text-lg font-semibold">{$t('common.edit')}: {topic.title}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="topic-title-edit">{$t('common.title')}</label>
        <Input id="topic-title-edit" bind:value={form.title} disabled={!can.update} />
        <InputError message={form.errors.title} />
    </div>

    {#if can.moderate}
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" bind:checked={form.is_sticky} />
            {$t('common.forum_sticky')}
        </label>

        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" bind:checked={form.is_locked} />
            {$t('common.forum_locked')}
        </label>
    {/if}

    <div>
        <Button type="submit" loading={form.processing} disabled={!can.update}>
            {$t('common.save')}
        </Button>
    </div>
</form>