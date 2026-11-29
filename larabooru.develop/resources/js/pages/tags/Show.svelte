<script lang="ts">
    import { Link, usePage } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { PostGrid } from '@/components/posts';
    import { TagPill } from '@/components/tags';
    import TagModal from '@/components/tags/TagModal.svelte';
    import { Button } from '@/components/ui/button';
    import { openModal, readModal } from '@/lib/modals';
    import { t } from '@/stores/locale';
    import type { PostCardData } from '@/types/post';
    import type { TagCategory } from '@/types/tag';

    type TagRow = {
        id: number;
        name: string;
        slug: string;
        category: TagCategory;
        post_count: number;
        safe_post_count: number;
        is_ambiguous: boolean;
    };

    type AliasRow = {
        id: number;
        name: string;
        alias_name: string | null;
        is_pending: boolean;
        reason: string | null;
        created_at: string | null;
    };

    type ImplicationRow = {
        id: number;
        predicate_name: string | null;
        consequent_name: string | null;
        is_pending: boolean;
        reason: string | null;
    };

    /** Props — `Tags/Show` (docs/props-contract.md; добавлена в AI-Фазе 7.4). */
    interface Props {
        tag: TagRow;
        posts: PostCardData[];
        aliases: AliasRow[];
        implications: ImplicationRow[];
        relatedTags: TagRow[];
        categories: { value: string; label: string }[];
        can: { edit: boolean; manage_tags: boolean };
    }

    let {
        tag,
        posts,
        aliases,
        implications,
        relatedTags,
        categories,
        can,
    }: Props = $props();

    const page = usePage();
    const modal = $derived(readModal(page.url));
</script>

<AppHead title={tag.name} />

<div class="flex flex-col gap-5" data-page="tags-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <!-- Имя тега — заголовок страницы (V1): раньше первый заголовок
                 документа был `h2` ниже, иерархия начиналась со второго уровня. -->
            <h1 class="text-xl font-semibold tracking-tight">
                {tag.name.replace(/_/g, ' ')}
            </h1>
            <span class="text-muted-foreground text-sm">
                {$t(`common.tag_category.${tag.category}`)} · {$t(
                    'common.posts_count',
                )}: {tag.post_count}
                · safe: {tag.safe_post_count}
            </span>
        </div>

        <div class="flex gap-2">
            <Button variant="outline" size="sm" asChild>
                {#snippet children(buttonProps)}
                    <Link href={`/posts?tags=${tag.name}`} {...buttonProps}>
                        {$t('tags.tag_posts')}
                    </Link>
                {/snippet}
            </Button>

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
        </div>
    </header>

    {#if relatedTags.length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('tags.tag_related')}</h2>
            <div class="flex flex-wrap gap-1">
                {#each relatedTags as related (related.id)}
                    <TagPill
                        name={related.name}
                        category={related.category}
                        postCount={related.post_count}
                        href={`/tags/${related.slug}`}
                    />
                {/each}
            </div>
        </section>
    {/if}

    {#if aliases.length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('tags.tag_aliases')}</h2>
            <ul class="grid gap-1 text-sm">
                {#each aliases as alias (alias.id)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">{alias.name}</span> →
                        {alias.alias_name ?? '—'}
                        {#if alias.is_pending}
                            <span class="text-xs">
                                ({$t('tags.alias_pending')})
                            </span>
                        {/if}
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    {#if implications.length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('tags.tag_implications')}</h2>
            <ul class="grid gap-1 text-sm">
                {#each implications as implication (implication.id)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">
                            {implication.predicate_name ?? '—'}
                        </span>
                        ⇒
                        {implication.consequent_name ?? '—'}
                        {#if implication.is_pending}
                            <span class="text-xs">
                                ({$t('common.pending')})
                            </span>
                        {/if}
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('tags.tag_posts')}</h2>
        <PostGrid
            {posts}
            emptyTitle={$t('common.posts_empty')}
            emptyDescription={$t('common.posts_empty_hint')}
        />
    </section>
</div>

{#if modal.name === 'edit'}
    <TagModal {tag} {categories} />
{/if}
