<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    /** Props — `Forum/Create` (docs/props-contract.md; добавлена в AI-Фазе 7.7). */
    interface Props {
        can?: { create: boolean };
    }

    let { can = { create: true } }: Props = $props();

    const form = useForm({ title: '', body: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/forum');
    }
</script>

<AppHead title={$t('common.forum_new_topic')} />

<form class="mx-auto flex max-w-xl flex-col gap-4" onsubmit={submit} data-page="forum-create">
    <h1 class="text-lg font-semibold">{$t('common.forum_new_topic')}</h1>

    <div class="grid gap-2">
        <label class="text-sm" for="topic-title">{$t('common.title')}</label>
        <Input id="topic-title" bind:value={form.title} disabled={!can.create} />
        <InputError message={form.errors.title} />
    </div>

    <div class="grid gap-2">
        <label class="text-sm" for="topic-body">{$t('common.forum_reply')}</label>
        <Textarea id="topic-body" bind:value={form.body} rows={6} disabled={!can.create} />
        <InputError message={form.errors.body} />
    </div>

    <div>
        <Button type="submit" loading={form.processing} disabled={form.title === '' || form.body === ''}>
            {$t('common.create')}
        </Button>
    </div>
</form>