<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { PostGrid } from '@/components/posts';
    import { TagPill } from '@/components/tags';
    import { Button } from '@/components/ui/button';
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
        can: { edit: boolean; manage_tags: boolean };
    }

    let { tag, posts, aliases, implications, relatedTags, can }: Props = $props();
</script>

<AppHead title={tag.name} />

<div class="flex flex-col gap-5" data-page="tags-show">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <TagPill name={tag.name} category={tag.category} postCount={tag.post_count} />
            <span class="text-muted-foreground text-sm">
                {$t(`common.tag_category.${tag.category}`)} · {$t('common.posts_count')}: {tag.post_count}
                · safe: {tag.safe_post_count}
            </span>
        </div>

        <div class="flex gap-2">
            <Button variant="outline" size="sm" asChild>
                {#snippet children(buttonProps)}
                    <Link href={`/posts?tags=${tag.name}`} {...buttonProps}>
                        {$t('common.tag_posts')}
                    </Link>
                {/snippet}
            </Button>

            {#if can.edit}
                <Button variant="outline" size="sm" asChild>
                    {#snippet children(buttonProps)}
                        <Link href={`/tags/${tag.slug}/edit`} {...buttonProps}>
                            {$t('common.edit')}
                        </Link>
                    {/snippet}
                </Button>
            {/if}
        </div>
    </header>

    {#if relatedTags.length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('common.tag_related')}</h2>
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
            <h2 class="text-sm font-semibold">{$t('common.tag_aliases')}</h2>
            <ul class="grid gap-1 text-sm">
                {#each aliases as alias (alias.id)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">{alias.name}</span> →
                        {alias.alias_name ?? '—'}
                        {#if alias.is_pending}
                            <span class="text-xs">({$t('common.alias_pending')})</span>
                        {/if}
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    {#if implications.length > 0}
        <section class="grid gap-1">
            <h2 class="text-sm font-semibold">{$t('common.tag_implications')}</h2>
            <ul class="grid gap-1 text-sm">
                {#each implications as implication (implication.id)}
                    <li class="text-muted-foreground">
                        <span class="text-foreground">{implication.predicate_name ?? '—'}</span> ⇒
                        {implication.consequent_name ?? '—'}
                        {#if implication.is_pending}
                            <span class="text-xs">({$t('common.pending')})</span>
                        {/if}
                    </li>
                {/each}
            </ul>
        </section>
    {/if}

    <section class="grid gap-2">
        <h2 class="text-sm font-semibold">{$t('common.tag_posts')}</h2>
        <PostGrid
            posts={posts}
            emptyTitle={$t('common.posts_empty')}
            emptyDescription={$t('common.posts_empty_hint')}
        />
    </section>
</div>