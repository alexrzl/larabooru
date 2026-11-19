<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { Button } from '@/components/ui/button';
    import { PaginationLinks } from '@/components/ui/pagination-links';
    import { t } from '@/stores/locale';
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

    /** Props — docs/props-contract.md, `Tags/Index` (10.3). */
    interface Props {
        tags: {
            data: TagRow[];
            meta: {
                current_page: number;
                last_page: number;
                per_page: number;
                total: number;
            };
            links: { url: string | null; label: string; active: boolean }[];
        };
        categories: { value: string; label: string }[];
        filters: {
            search: string;
            category: string | null;
            sort: 'name' | 'post_count';
        };
        can: { manage_tags: boolean };
    }

    let { tags, categories, filters, can }: Props = $props();

    let search = $state(untrack(() => filters.search));
    let category = $state(untrack(() => filters.category ?? ''));
    let sort = $state(untrack(() => filters.sort));
</script>

<AppHead title={$t('common.tags')} />

<div class="flex flex-col gap-4" data-page="tags-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.tags')}
            <span class="text-muted-foreground text-sm font-normal">{tags.meta.total}</span>
        </h1>

        {#if can.manage_tags}
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" asChild>
                    {#snippet children(buttonProps)}
                        <Link href="/tags/aliases" {...buttonProps}>{$t('common.tag_aliases')}</Link>
                    {/snippet}
                </Button>
                <Button variant="outline" size="sm" asChild>
                    {#snippet children(buttonProps)}
                        <Link href="/tags/implications" {...buttonProps}>
                            {$t('common.tag_implications')}
                        </Link>
                    {/snippet}
                </Button>
            </div>
        {/if}
    </header>

    <Form
        method="get"
        action="/tags"
        class="grid gap-3 rounded-lg border p-3 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end"
    >
        <div class="grid gap-1">
            <label class="text-xs" for="tag-search">{$t('common.search')}</label>
            <input
                id="tag-search"
                name="search"
                bind:value={search}
                placeholder={$t('common.tag_search_placeholder')}
                class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
            />
        </div>

        <div class="grid gap-1">
            <label class="text-xs" for="tag-category">{$t('common.tag_category.general')}</label>
            <select
                id="tag-category"
                name="category"
                bind:value={category}
                class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
            >
                <option value="">{$t('common.any')}</option>
                {#each categories as item (item.value)}
                    <option value={item.value}>{item.label}</option>
                {/each}
            </select>
        </div>

        <div class="grid gap-1">
            <label class="text-xs" for="tag-sort">{$t('common.sort')}</label>
            <select
                id="tag-sort"
                name="sort"
                bind:value={sort}
                class="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
            >
                <option value="name">{$t('common.tag_sort_name')}</option>
                <option value="post_count">{$t('common.tag_sort_post_count')}</option>
            </select>
        </div>

        <Button type="submit">{$t('common.apply')}</Button>
    </Form>

    {#if tags.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('common.tags_empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th class="p-2 font-medium">{$t('common.tags')}</th>
                        <th class="p-2 font-medium">{$t('common.tag_category.general')}</th>
                        <th class="p-2 text-right font-medium">{$t('common.posts_count')}</th>
                        <th class="p-2 text-right font-medium">safe</th>
                        <th class="p-2 font-medium"></th>
                    </tr>
                </thead>
                <tbody>
                    {#each tags.data as tag (tag.id)}
                        <tr class="border-t">
                            <td class="p-2">
                                <Link href={`/tags/${tag.slug}`} class="hover:underline">{tag.name}</Link>
                                {#if tag.is_ambiguous}
                                    <span class="text-muted-foreground text-xs">
                                        ({$t('common.is_ambiguous')})
                                    </span>
                                {/if}
                            </td>
                            <td class="text-muted-foreground p-2">
                                {$t(`common.tag_category.${tag.category}`)}
                            </td>
                            <td class="p-2 text-right">{tag.post_count}</td>
                            <td class="text-muted-foreground p-2 text-right">{tag.safe_post_count}</td>
                            <td class="p-2 text-right">
                                {#if can.manage_tags}
                                    <Link
                                        href={`/tags/${tag.slug}/edit`}
                                        class="text-xs underline-offset-2 hover:underline"
                                    >
                                        {$t('common.edit')}
                                    </Link>
                                {/if}
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    <PaginationLinks links={tags.links} />
</div>