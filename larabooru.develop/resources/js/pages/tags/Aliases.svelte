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

    type AliasRow = {
        id: number;
        name: string;
        alias_name: string | null;
        is_pending: boolean;
        reason: string | null;
        created_at: string | null;
    };

    /** Props — `Tags/Aliases` (docs/props-contract.md; добавлена в AI-Фазе 7.4). */
    interface Props {
        aliases: {
            data: AliasRow[];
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

    let { aliases, tagOptions, can }: Props = $props();

    const form = useForm({ name: '', alias_id: '', reason: '' });

    function submit(event: SubmitEvent): void {
        event.preventDefault();
        form.post('/tag-aliases', {
            preserveScroll: true,
            onSuccess: () => form.reset('name', 'reason'),
        });
    }

    function approve(id: number): void {
        router.patch(
            `/tag-aliases/${id}/approve`,
            {},
            { preserveScroll: true },
        );
    }

    function destroy(id: number): void {
        router.delete(`/tag-aliases/${id}`, { preserveScroll: true });
    }
</script>

<AppHead title={$t('tags.tag_aliases')} />

<div class="flex flex-col gap-4" data-page="tags-aliases">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('tags.tag_aliases')}
            <span class="text-muted-foreground text-sm font-normal">
                {aliases.meta.total}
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
                <label class="text-xs" for="alias-name">
                    {$t('common.tags')}
                </label>
                <Input
                    id="alias-name"
                    bind:value={form.name}
                    placeholder="old_name"
                />
                <InputError message={form.errors.name} />
            </div>

            <div class="grid gap-1">
                <label class="text-xs" for="alias-target">
                    {$t('tags.alias_target')}
                </label>
                <Select bind:value={form.alias_id}>
                    <SelectTrigger id="alias-target" class="w-full">
                        {tagOptions.find(
                            (tag) => String(tag.id) === form.alias_id,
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
                <InputError message={form.errors.alias_id} />
            </div>

            <div class="grid gap-1">
                <label class="text-xs" for="alias-reason">
                    {$t('common.reason')}
                </label>
                <Input id="alias-reason" bind:value={form.reason} />
                <InputError message={form.errors.reason} />
            </div>

            <Button
                type="submit"
                loading={form.processing}
                disabled={form.name === '' || form.alias_id === ''}
            >
                {$t('tags.alias_create')}
            </Button>
        </form>
    {/if}

    {#if aliases.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.tags')}</th>
                        <th class="p-2 font-medium">
                            {$t('tags.alias_target')}
                        </th>
                        <th class="p-2 font-medium">{$t('common.reason')}</th>
                        <th class="p-2 font-medium">{$t('common.status')}</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each aliases.data as alias (alias.id)}
                        <tr class="border-t">
                            <td class="p-2 font-mono">{alias.name}</td>
                            <td class="p-2">{alias.alias_name ?? '—'}</td>
                            <td class="text-muted-foreground p-2">
                                {alias.reason ?? '—'}
                            </td>
                            <td class="p-2">
                                {#if alias.is_pending}
                                    {$t('tags.alias_pending')}
                                {:else}
                                    {$t('common.success')}
                                {/if}
                            </td>
                            <td class="flex justify-end gap-2 p-2">
                                {#if can.approve && alias.is_pending}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onclick={() => approve(alias.id)}
                                    >
                                        {$t('common.approve')}
                                    </Button>
                                {/if}
                                {#if can.approve}
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onclick={() => destroy(alias.id)}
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

    <PaginationLinks links={aliases.links} />
</div>
