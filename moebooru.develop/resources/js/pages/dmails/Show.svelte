<script lang="ts">
    import { useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Textarea } from '@/components/ui/textarea';
    import { t } from '@/stores/locale';

    type MessageRow = {
        ulid: string;
        body: string;
        has_seen: boolean;
        created_at: string | null;
        from_name: string | null;
    };

    /** Props — `Dmails/Show` (docs/props-contract.md; добавлена в AI-Фазе 7.10). */
    interface Props {
        thread: { id: number; subject: string; created_at: string | null };
        messages: MessageRow[];
        can: { reply: boolean };
    }

    let { thread, messages, can }: Props = $props();

    const form = useForm({ thread_id: untrack(() => thread.id), body: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post('/dmails', {
            preserveScroll: true,
            onSuccess: () => form.reset('body'),
        });
    }

    const formatDate = (value: string | null): string =>
        value === null ? '' : new Date(value).toLocaleString();
</script>

<AppHead title={thread.subject} />

<div class="flex flex-col gap-4" data-page="dmails-show">
    <h1 class="text-lg font-semibold">{thread.subject}</h1>

    <ul class="grid gap-3">
        {#each messages as message (message.ulid)}
            <li class="rounded-lg border p-3">
                <div class="text-muted-foreground flex items-center gap-2 text-xs">
                    <span class="text-foreground text-sm font-medium">{message.from_name ?? '—'}</span>
                    <span>{formatDate(message.created_at)}</span>
                </div>
                <p class="mt-2 text-sm whitespace-pre-line">{message.body}</p>
            </li>
        {/each}
    </ul>

    {#if can.reply}
        <form class="grid gap-2 rounded-lg border p-3" onsubmit={submit}>
            <Textarea bind:value={form.body} rows={3} placeholder={$t('common.message')} />
            <InputError message={form.errors.body} />
            <div>
                <Button type="submit" loading={form.processing} disabled={form.body === ''}>
                    {$t('common.reply')}
                </Button>
            </div>
        </form>
    {/if}
</div>