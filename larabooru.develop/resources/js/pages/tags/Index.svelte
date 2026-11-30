<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import TagModal from '@/components/tags/TagModal.svelte';
    import TagColorsDialog from '@/components/tags/TagColorsDialog.svelte';
    import TagHistoryDialog from '@/components/tags/TagHistoryDialog.svelte';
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
    import type { TagCategory } from '@/types/tag';

    type TagRow = {
        id: number;
        name: string;
        slug: string;
        category: TagCategory;
        post_count: number;
        safe_post_count: number;
        is_ambiguous: boolean;
        is_disabled?: boolean;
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
        can: {
            manage_tags: boolean;
            manage_colors?: boolean;
            manage_history?: boolean;
        };
        tagColors?: Record<string, string>;
    }

    let { tags, categories, filters, can, tagColors = {} }: Props = $props();

    let search = $state(untrack(() => filters.search));
    let category = $state(untrack(() => filters.category ?? 'any'));
    let sort = $state(untrack(() => filters.sort));

    /** Редактируемый тег: окно открывается на месте, без перехода на страницу тега. */
    let editing = $state<TagRow | null>(null);

    const categoryLabel = $derived(
        categories.find((item) => item.value === category)?.label ?? category,
    );
</script>

<AppHead title={$t('common.tags')} />

<div class="flex flex-col gap-4" data-page="tags-index">
    <header class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold">
            {$t('common.tags')}
            <span class="text-muted-foreground text-sm font-normal">
                {tags.meta.total}
            </span>
        </h1>

        {#if can.manage_tags}
            <div class="flex flex-wrap gap-2">
                {#if can.manage_colors}
                    <TagColorsDialog {categories} colors={tagColors} />
                {/if}
                <Button variant="outline" size="sm" asChild>
                    {#snippet children(buttonProps)}
                        <Link href="/tags/aliases" {...buttonProps}>
                            {$t('tags.tag_aliases')}
                        </Link>
                    {/snippet}
                </Button>
                <Button variant="outline" size="sm" asChild>
                    {#snippet children(buttonProps)}
                        <Link href="/tags/implications" {...buttonProps}>
                            {$t('tags.tag_implications')}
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
        <div class="grid min-w-0 gap-1">
            <label class="text-xs" for="tag-search">
                {$t('tags.search')}
            </label>
            <Input
                id="tag-search"
                name="search"
                bind:value={search}
                placeholder={$t('tags.tag_search_placeholder')}
            />
        </div>

        <div class="grid min-w-0 gap-1">
            <label class="text-xs" for="tag-category">
                {$t('tags.category_column')}
            </label>
            <Select bind:value={category}>
                <SelectTrigger id="tag-category" class="w-full">
                    {category === 'any' ? $t('common.any') : categoryLabel}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="any">{$t('common.any')}</SelectItem>
                    {#each categories as item (item.value)}
                        <SelectItem value={item.value}>{item.label}</SelectItem>
                    {/each}
                </SelectContent>
            </Select>
            <!-- GET-фильтры отправляются формой: значение Select дублируем скрытым полем. -->
            <input
                type="hidden"
                name="category"
                value={category === 'any' ? '' : category}
            />
        </div>

        <div class="grid min-w-0 gap-1">
            <label class="text-xs" for="tag-sort">{$t('common.sort')}</label>
            <Select bind:value={sort}>
                <SelectTrigger id="tag-sort" class="w-full">
                    {sort === 'name'
                        ? $t('tags.tag_sort_name')
                        : $t('tags.tag_sort_post_count')}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="name">
                        {$t('tags.tag_sort_name')}
                    </SelectItem>
                    <SelectItem value="post_count">
                        {$t('tags.tag_sort_post_count')}
                    </SelectItem>
                </SelectContent>
            </Select>
            <input type="hidden" name="sort" value={sort} />
        </div>

        <Button type="submit">{$t('common.apply')}</Button>
    </Form>

    {#if tags.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('tags.tags_empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        <th scope="col" class="p-2 font-medium">
                            {$t('common.tags')}
                        </th>
                        <th scope="col" class="p-2 font-medium">
                            {$t('tags.category_column')}
                        </th>
                        <th scope="col" class="p-2 text-right font-medium">
                            {$t('common.posts_count')}
                        </th>
                        <th scope="col" class="p-2 text-right font-medium">
                            {$t('tags.safe_posts')}
                        </th>
                        <th scope="col" class="p-2 font-medium">
                            <span class="sr-only">{$t('common.actions')}</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {#each tags.data as tag (tag.id)}
                        <tr class="border-t">
                            <td class="p-2">
                                <Link
                                    href={`/tags/${tag.slug}`}
                                    class="hover:underline"
                                >
                                    {tag.name}
                                </Link>
                                {#if tag.is_disabled}
                                    <span class="text-muted-foreground text-xs">
                                        ({$t('tags.disabled')})
                                    </span>
                                {/if}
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
                            <td class="text-muted-foreground p-2 text-right">
                                {tag.safe_post_count}
                            </td>
                            <td class="p-2 text-right">
                                {#if can.manage_tags}
                                    <span
                                        class="inline-flex items-center gap-3"
                                    >
                                        <button
                                            type="button"
                                            class="text-xs underline-offset-2 hover:underline"
                                            data-test="tag-edit"
                                            onclick={() => (editing = tag)}
                                        >
                                            {$t('common.edit')}
                                        </button>
                                        {#if can.manage_history}
                                            <TagHistoryDialog
                                                tag={{
                                                    slug: tag.slug,
                                                    name: tag.name,
                                                    is_disabled:
                                                        tag.is_disabled,
                                                }}
                                            />
                                        {/if}
                                    </span>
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

{#if editing}
    <TagModal tag={editing} {categories} onclose={() => (editing = null)} />
{/if}
