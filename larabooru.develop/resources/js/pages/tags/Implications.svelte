<script lang="ts">
    import { router, useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import {
        Select,
        SelectContent,
        SelectItem,
        SelectTrigger,
    } from '@/components/ui/select';
    import { t } from '@/stores/locale';

    type ImplicationRow = {
        id: number;
        predicate_id: number;
        consequent_id: number;
        predicate_name: string | null;
        consequent_name: string | null;
        is_pending: boolean;
        reason: string | null;
        created_at: string | null;
    };

    /** Props — `Tags/Implications` (docs/props-contract.md; добавлена в AI-Фазе 7.4). */
    interface Props {
        implications: {
            data: ImplicationRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        /** Справочник тегов для формы (топ-200 по числу постов). */
        tagOptions: { id: number; name: string }[];
        can: { create: boolean; approve: boolean };
    }

    let { implications, tagOptions, can }: Props = $props();

    const form = useForm({ predicate_id: '', consequent_id: '', reason: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/tag-implications', {
            preserveScroll: true,
            onSuccess: () => form.reset('reason'),
        });
    }

    function approve(id: number): void {
        router.patch(
            `/tag-implications/${id}/approve`,
            {},
            { preserveScroll: true },
        );
    }

    function destroy(id: number): void {
        router.delete(`/tag-implications/${id}`, { preserveScroll: true });
    }
</script>

<AppHead title={$t('tags.tag_implications')} />

<div class="flex flex-col gap-4" data-page="tags-implications">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('tags.tag_implications')}
            <span class="text-muted-foreground text-sm font-normal">
                {implications.meta.total}
            </span>
        </h1>
        <Button variant="outline" size="sm" asChild>
            {#snippet children(buttonProps)}
                <a href="/tags" {...buttonProps}>{$t('common.tags')}</a>
            {/snippet}
        </Button>
    </header>

    {#if can.create}
        <form
            class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end"
            onsubmit={submit}
        >
            <div class="grid gap-1">
                <label class="text-xs" for="implication-predicate">
                    {$t('tags.predicate')}
                </label>
                <Select bind:value={form.predicate_id}>
                    <SelectTrigger id="implication-predicate" class="w-full">
                        {tagOptions.find(
                            (tag) => String(tag.id) === form.predicate_id,
                        )?.name ?? '—'}
                    </SelectTrigger>
                    <SelectContent>
                        {#each tagOptions as tag (tag.id)}
                            <SelectItem value={String(tag.id)}>
                                {tag.name}
                            </SelectItem>
                        {/each}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.predicate_id} />
            </div>

            <div class="grid gap-1">
                <label class="text-xs" for="implication-consequent">
                    {$t('tags.consequent')}
                </label>
                <Select bind:value={form.consequent_id}>
                    <SelectTrigger id="implication-consequent" class="w-full">
                        {tagOptions.find(
                            (tag) => String(tag.id) === form.consequent_id,
                        )?.name ?? '—'}
                    </SelectTrigger>
                    <SelectContent>
                        {#each tagOptions as tag (tag.id)}
                            <SelectItem value={String(tag.id)}>
                                {tag.name}
                            </SelectItem>
                        {/each}
                    </SelectContent>
                </Select>
                <InputError message={form.errors.consequent_id} />
            </div>

            <div class="grid gap-1">
                <label class="text-xs" for="implication-reason">
                    {$t('common.reason')}
                </label>
                <Input id="implication-reason" bind:value={form.reason} />
                <InputError message={form.errors.reason} />
            </div>

            <Button
                type="submit"
                loading={form.processing}
                disabled={form.predicate_id === '' || form.consequent_id === ''}
            >
                {$t('tags.implication_create')}
            </Button>
        </form>
    {/if}

    {#if implications.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('tags.predicate')}</th>
                        <th class="p-2 font-medium">{$t('tags.consequent')}</th>
                        <th class="p-2 font-medium">{$t('common.reason')}</th>
                        <th class="p-2 font-medium">{$t('common.status')}</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each implications.data as implication (implication.id)}
                        <tr class="border-t">
                            <td class="p-2 font-mono">
                                {implication.predicate_name ?? '—'}
                            </td>
                            <td class="p-2 font-mono">
                                {implication.consequent_name ?? '—'}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {implication.reason ?? '—'}
                            </td>
                            <td class="p-2">
                                {#if implication.is_pending}
                                    {$t('common.pending')}
                                {:else}
                                    {$t('common.success')}
                                {/if}
                            </td>
                            <td class="flex justify-end gap-2 p-2">
                                {#if can.approve && implication.is_pending}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onclick={() => approve(implication.id)}
                                    >
                                        {$t('common.approve')}
                                    </Button>
                                {/if}
                                {#if can.approve}
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onclick={() => destroy(implication.id)}
                                    >
                                        {$t('common.delete')}
                                    </Button>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={implications.links} />
</div>
