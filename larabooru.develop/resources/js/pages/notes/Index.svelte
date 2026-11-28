<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { t } from '@/stores/locale';

    type NoteRow = {
        ulid: string;
        post_id: number;
        post_ulid: string | null;
        version: number;
        is_active: boolean;
        type: string;
        body: string | null;
        created_at: string | null;
        author?: { id: number | null; name: string | null };
    };

    /** Props — `Notes/Index` (docs/props-contract.md; добавлена в AI-Фазе 7.9). */
    interface Props {
        notes: {
            data: NoteRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        can: { moderate: boolean };
    }

    let { notes, can }: Props = $props();

    function destroy(ulid: string): void {
        router.delete(`/notes/${ulid}`, { preserveScroll: true });
    }
</script>

<AppHead title={$t('common.notes_moderation')} />

<div class="flex flex-col gap-4" data-page="notes-index">
    <h1 class="text-lg font-semibold">
        {$t('common.notes_moderation')}
        <span class="text-muted-foreground text-sm font-normal">
            {notes.meta.total}
        </span>
    </h1>

    {#if notes.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.posts')}</th>
                        <th class="p-2 font-medium">{$t('notes.note_type')}</th>
                        <th class="p-2 font-medium">{$t('notes.note_body')}</th>
                        <th class="p-2 font-medium">{$t('common.status')}</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each notes.data as note (note.ulid)}
                        <tr class="border-t">
                            <td class="p-2">
                                {#if note.post_ulid}
                                    <Link
                                        href={`/posts/${note.post_ulid}`}
                                        class="hover:underline"
                                    >
                                        #{note.post_id}
                                    </Link>
                                {:else}
                                    #{note.post_id}
                                {/if}
                            </td>
                            <td class="p-2 font-mono text-xs">{note.type}</td>
                            <td class="text-muted-foreground p-2">
                                {note.body ?? '—'}
                            </td>
                            <td class="p-2">
                                {note.is_active ? $t('common.active') : '—'}
                                <span class="text-muted-foreground text-xs">
                                    v{note.version}
                                </span>
                            </td>
                            <td class="p-2 text-right">
                                {#if can.moderate}
                                    <Button
                                        size="sm"
                                        variant="destructive"
                                        onclick={() => destroy(note.ulid)}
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

    <PaginationLinks links={notes.links} />
</div>
