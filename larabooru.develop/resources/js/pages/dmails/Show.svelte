<script lang="ts">
    import { page, router, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { toast } from 'svelte-sonner';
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
        edited_at?: string | null;
        from_id: number | null;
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

    const currentUserId = $derived(page.props.auth?.user?.id ?? null);

    /** Правка своего отправленного сообщения (только автор). */
    let editingUlid = $state<string | null>(null);
    let editBody = $state('');

    function startEdit(message: MessageRow): void {
        editingUlid = message.ulid;
        editBody = message.body;
    }

    function saveEdit(message: MessageRow): void {
        router.patch(
            `/dmails/${message.ulid}`,
            { body: editBody },
            { preserveScroll: true, onSuccess: () => (editingUlid = null) },
        );
    }

    function submit(event: SubmitEvent): void {
        event.preventDefault();

        form.post('/dmails', {
            preserveScroll: true,
            onStart: () => toast.info($t('common.sending')),
            onSuccess: () => {
                toast.success($t('common.message_sent_hint'));
                form.reset('body');
            },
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
                <div
                    class="text-muted-foreground flex items-center gap-2 text-xs"
                >
                    <span class="text-foreground text-sm font-medium">
                        {message.from_name ?? '—'}
                    </span>
                    <span>{formatDate(message.created_at)}</span>
                    {#if message.edited_at}
                        <span>({$t('common.edited')})</span>
                    {/if}
                    {#if currentUserId !== null && message.from_id === currentUserId && editingUlid !== message.ulid}
                        <button
                            type="button"
                            class="hover:text-foreground ml-auto text-xs underline-offset-2 hover:underline"
                            data-test="dmail-edit"
                            onclick={() => startEdit(message)}
                        >
                            {$t('common.edit')}
                        </button>
                    {/if}
                </div>

                {#if editingUlid === message.ulid}
                    <div class="mt-2 grid gap-2">
                        <Textarea bind:value={editBody} rows={3} />
                        <div class="flex gap-2">
                            <Button size="sm" onclick={() => saveEdit(message)}>
                                {$t('common.save')}
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onclick={() => (editingUlid = null)}
                            >
                                {$t('common.cancel')}
                            </Button>
                        </div>
                    </div>
                {:else}
                    <p class="mt-2 text-sm whitespace-pre-line">
                        {message.body}
                    </p>
                {/if}
            </li>
        {/each}
    </ul>

    {#if can.reply}
        <form class="grid gap-2 rounded-lg border p-3" onsubmit={submit}>
            <Textarea
                bind:value={form.body}
                rows={3}
                placeholder={$t('common.message')}
            />
            <InputError message={form.errors.body} />
            <div>
                <Button
                    type="submit"
                    loading={form.processing}
                    disabled={form.body === ''}
                >
                    {$t('common.reply')}
                </Button>
            </div>
        </form>
    {/if}
</div>
