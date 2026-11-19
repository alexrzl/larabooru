<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { PostGrid } from '@/components/posts';
    import { TagInput, TagPill } from '@/components/tags';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { t } from '@/stores/locale';
    import type { PostCardData } from '@/types/post';
    import type { TagSuggestion } from '@/types/tag';

    /** Props — docs/props-contract.md, `Posts/Index` (10.3). */
    interface Props {
        posts: {
            data: PostCardData[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        filters: {
            tags: string;
            rating: string | null;
            sort: 'newest' | 'score' | 'favorites';
        };
        relatedTags: TagSuggestion[];
        can: {
            create_post: boolean;
        };
    }

    let { posts, filters, relatedTags, can }: Props = $props();

    // Фильтры — локальное состояние, инициализируется из props (`untrack`: берём именно начальные значения).
    let tags = $state(untrack(() => filters.tags));
    let rating = $state(untrack(() => filters.rating ?? ''));
    let sort = $state(untrack(() => filters.sort));
</script>

<AppHead title={$t('common.posts')} />

<div class="flex flex-col gap-4" data-page="posts-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.posts')}
            <span class="text-muted-foreground text-sm font-normal">{posts.meta.total}</span>
        </h1>

        {#if can.create_post}
            <Button asChild>
                {#snippet children(buttonProps)}
                    <Link href="/posts/create" {...buttonProps}>{$t('common.upload_title')}</Link>
                {/snippet}
            </Button>
        {/if}
    </header>

    <!-- Фильтры — GET-форма: значения попадают в query-строку (props `filters`). -->
    <Form
        method="get"
        action="/posts"
        class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end"
    >
        <div class="grid gap-1">
            <label class="text-xs" for="filter-tags">{$t('common.tags')}</label>
            <TagInput
                id="filter-tags"
                name="tags"
                bind:value={tags}
                placeholder={$t('common.tags_placeholder')}
            />
        </div>

        <div class="grid gap-1">
            <label class="text-xs" for="filter-rating">{$t('common.rating')}</label>
            <select
                id="filter-rating"
                name="rating"
                bind:value={rating}
                class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
            >
                <option value="">{$t('common.any')}</option>
                <option value="safe">safe</option>
                <option value="questionable">questionable</option>
                <option value="explicit">explicit</option>
            </select>
        </div>

        <div class="grid gap-1">
            <label class="text-xs" for="filter-sort">{$t('common.sort')}</label>
            <select
                id="filter-sort"
                name="sort"
                bind:value={sort}
                class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
            >
                <option value="newest">{$t('common.sort_newest')}</option>
                <option value="score">{$t('common.sort_score')}</option>
                <option value="favorites">{$t('common.sort_favorites')}</option>
            </select>
        </div>

        <Button type="submit">{$t('common.apply')}</Button>
    </Form>

    {#if relatedTags.length > 0}
        <div class="flex flex-wrap items-center gap-1" data-slot="related-tags">
            <span class="text-muted-foreground text-xs">{$t('common.related_tags')}:</span>
            {#each relatedTags as tag (tag.id)}
                <TagPill
                    name={tag.name}
                    category={tag.category}
                    postCount={tag.post_count}
                    href={`/posts?tags=${tag.name}`}
                />
            {/each}
        </div>
    {/if}

    <PostGrid
        posts={posts.data}
        emptyTitle={$t('common.posts_empty')}
        emptyDescription={$t('common.posts_empty_hint')}
    />

    <PaginationLinks links={posts.links} />
</div>
