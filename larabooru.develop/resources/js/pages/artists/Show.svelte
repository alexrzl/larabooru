<script lang="ts">
    import { Link, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ArtistModal from '@/components/artists/ArtistModal.svelte';
    import { PostGrid } from '@/components/posts';
    import { Button } from '@/components/ui/button';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import type { PostCardData } from '@/types/post';

    type ArtistRow = {
        ulid: string;
        name: string;
        alias_name: string | null;
        group_name: string | null;
        created_at: string | null;
    };

    type UrlRow = {
        id: number;
        artist_id: number;
        url: string;
        normalized_url: string | null;
    };

    /** Props — `Artists/Show` (docs/props-contract.md; добавлена в AI-Фазе 7.5). */
    interface Props {
        artist: ArtistRow;
        urls: UrlRow[];
        posts: PostCardData[];
        can: { edit: boolean };
    }

    let { artist, urls, posts, can }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));
</script>

<AppHead title={artist.name} />

<div class="flex flex-col gap-5" data-page="artists-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="grid gap-1">
            <h1 class="text-lg font-semibold">{artist.name}</h1>
            <p class="text-muted-foreground text-sm">
                {#if artist.alias_name}
                    {$t('common.artist_alias_of')}: {artist.alias_name}
                {/if}
                {#if artist.group_name}
                    {$t('common.artist_group')}: {artist.group_name}
                {/if}
            </p>
        </div>

        {#if can.edit}
            <Button
                variant="outline"
                size="sm"
                type="button"
                onclick={() => openModal('edit')}
            >
                {$t('common.edit')}
            </Button>
        {/if}
    </header>

    {#if urls.length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('common.artist_urls')}</h2>
            <ul class="grid gap-1 text-sm">
                {#each urls as url (url.id)}
                    <li class="min-w-0">
                        <a
                            class="break-all underline-offset-2 hover:underline"
                            href={url.url}
                            rel="noreferrer noopener"
                            target="_blank"
                        >
                            {url.url}
                        </a>
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('common.posts')}</h2>
        <PostGrid
            {posts}
            emptyTitle={$t('common.posts_empty')}
            emptyDescription={$t('common.posts_empty_hint')}
        />
    </section>
</div>

{#if modal.name === 'edit'}
    <ArtistModal mode="edit" {artist} {urls} />
{/if}
