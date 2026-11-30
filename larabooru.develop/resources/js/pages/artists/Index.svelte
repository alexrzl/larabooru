<script lang="ts">
    import { Form, Link, usePage } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ArtistModal from '@/components/artists/ArtistModal.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';

    type ArtistRow = {
        ulid: string;
        name: string;
        alias_name: string | null;
        group_name: string | null;
        created_at: string | null;
    };

    /** Props — `Artists/Index` (docs/props-contract.md; добавлена в AI-Фазе 7.5). */
    interface Props {
        artists: {
            data: ArtistRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        filters: { search: string };
        can: { create: boolean };
    }

    let { artists, filters, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));

    let search = $state(untrack(() => filters.search));
</script>

<AppHead title={$t('common.artists')} />

<div class="flex flex-col gap-4" data-page="artists-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.artists')}
            <span class="text-muted-foreground text-sm font-normal">
                {artists.meta.total}
            </span>
        </h1>
        {#if can.create}
            <Button type="button" onclick={() => openModal('create')}>
                {$t('common.create')}
            </Button>
        {/if}
    </header>

    <Form
        method="get"
        action="/artists"
        class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end"
    >
        <div class="grid gap-1">
            <label class="text-xs" for="artist-search">
                {$t('common.search')}
            </label>
            <input
                id="artist-search"
                name="search"
                bind:value={search}
                placeholder={$t('common.artist_search_placeholder')}
                class="border-input h-11 rounded-md border bg-transparent px-3 text-sm"
            />
        </div>
        <Button type="submit">{$t('common.apply')}</Button>
    </Form>

    {#if artists.data.length === 0}
        <p class="text-muted-foreground text-sm">
            {$t('common.artists_empty')}
        </p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.artists')}</th>
                        <th class="p-2 font-medium">
                            {$t('common.artist_alias_of')}
                        </th>
                        <th class="p-2 font-medium">
                            {$t('common.artist_group')}
                        </th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each artists.data as artist (artist.ulid)}
                        <tr class="border-t">
                            <td class="p-2">
                                <Link
                                    href={`/artists/${artist.ulid}`}
                                    class="hover:underline"
                                >
                                    {artist.name}
                                </Link>
                            </td>
                            <td class="text-muted-foreground p-2">
                                {artist.alias_name ?? '—'}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {artist.group_name ?? '—'}
                            </td>
                            <td class="p-2 text-right">
                                <Link
                                    href={`/artists/${artist.ulid}`}
                                    class="text-xs underline-offset-2 hover:underline"
                                >
                                    {$t('common.more')}
                                </Link>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={artists.links} />
</div>

{#if modal.name === 'create'}
    <ArtistModal mode="create" />
{/if}
