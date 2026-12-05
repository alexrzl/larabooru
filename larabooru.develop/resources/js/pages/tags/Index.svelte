<script lang="ts">
    import { Form, Link, router } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ConfirmDialog from '@/components/modals/ConfirmDialog.svelte';
    import TagModal from '@/components/tags/TagModal.svelte';
    import TagColorsDialog from '@/components/tags/TagColorsDialog.svelte';
    import TagHistoryDialog from '@/components/tags/TagHistoryDialog.svelte';
    import { Button } from '@/components/ui/button';
    import { Checkbox } from '@/components/ui/checkbox';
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
        is_protected?: boolean;
        /** Мягко удалён: виден только стаффу с `?trashed=1` (волна 15). */
        trashed?: boolean;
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
            /** «Показать удалённые» — только стаффу. */
            trashed: boolean;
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
    let showTrashed = $state(untrack(() => filters.trashed));

    /** Редактируемый тег: окно открывается на месте, без перехода на страницу тега. */
    let editing = $state<TagRow | null>(null);

    /**
     * Массовые операции (волна 15): выделение — только текущая страница.
     * Сервер принимает не больше 60 id (`TagBulkService::MAX_TAGS`).
     */
    let selected = $state<number[]>([]);
    let action = $state<string>('category');
    let bulkCategory = $state<string>(
        untrack(() => categories[0]?.value ?? 'general'),
    );
    let bulkError = $state<string | null>(null);
    let processing = $state(false);
    let confirmDelete = $state(false);

    const categoryLabel = $derived(
        categories.find((item) => item.value === category)?.label ?? category,
    );

    const selectedCount = $derived(selected.length);
    const allSelected = $derived(
        tags.data.length > 0 && selectedCount === tags.data.length,
    );

    const actionLabel = $derived(
        action === 'category'
            ? $t('tags.bulk_change_category')
            : action === 'disable'
              ? $t('tags.disable')
              : action === 'enable'
                ? $t('tags.enable')
                : action === 'delete'
                  ? $t('tags.delete_tag')
                  : $t('tags.restore'),
    );

    // Страница/фильтр сменились — выделение сбрасываем: чужие id не должны
    // уехать в запрос, а сервер всё равно примет только текущую страницу.
    $effect(() => {
        const visible = new Set(tags.data.map((tag) => tag.id));
        selected = untrack(() => selected.filter((id) => visible.has(id)));
    });

    function toggle(id: number): void {
        selected = selected.includes(id)
            ? selected.filter((item) => item !== id)
            : [...selected, id];
    }

    function toggleAll(): void {
        selected = allSelected ? [] : tags.data.map((tag) => tag.id);
    }

    function applyBulk(): void {
        if (selectedCount === 0) {
            return;
        }

        // Удаление — единственное необратимое из списка действие (мягкое, но
        // всё же): спрашиваем подтверждение, остальные применяем сразу.
        if (action === 'delete') {
            confirmDelete = true;

            return;
        }

        submitBulk();
    }

    function submitBulk(): void {
        bulkError = null;
        processing = true;

        router.patch(
            '/tags/bulk',
            {
                ids: selected,
                action,
                ...(action === 'category' ? { category: bulkCategory } : {}),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    selected = [];
                },
                onError: (errors) => {
                    bulkError =
                        errors.ids ?? errors.category ?? errors.action ?? null;
                },
                onFinish: () => {
                    processing = false;
                },
            },
        );
    }

    function confirmDeleteAction(): void {
        confirmDelete = false;
        submitBulk();
    }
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

        {#if can.manage_history}
            <!-- Вид удалённых: иначе массовое «восстановить» недостижимо —
                 мягко удалённые теги не попадают в обычный список. -->
            <label
                class="flex min-h-11 items-center gap-2 text-sm sm:col-span-4"
            >
                <Checkbox bind:checked={showTrashed} name="trashed" value="1" />
                {$t('tags.show_deleted')}
            </label>
        {/if}
    </Form>

    {#if can.manage_tags && selectedCount > 0}
        <!-- Липкая панель массовых операций: остаётся на виду, пока список
             прокручивается; на мобильном переносится по строкам. -->
        <div
            class="bg-background/95 supports-[backdrop-filter]:bg-background/80 sticky top-2 z-10 flex flex-wrap items-end gap-2 rounded-lg border p-3 shadow-sm backdrop-blur motion-reduce:transition-none"
            data-slot="tags-bulk-bar"
            role="group"
            aria-label={$t('tags.bulk_bar')}
        >
            <p class="text-sm" role="status">
                {$t('tags.bulk_selected', { count: selectedCount })}
            </p>

            <Select bind:value={action}>
                <SelectTrigger
                    class="w-full sm:w-56"
                    aria-label={$t('tags.bulk_bar')}
                >
                    {actionLabel}
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="category">
                        {$t('tags.bulk_change_category')}
                    </SelectItem>
                    <SelectItem value="disable">
                        {$t('tags.disable')}
                    </SelectItem>
                    <SelectItem value="enable">{$t('tags.enable')}</SelectItem>
                    <SelectItem value="delete">
                        {$t('tags.delete_tag')}
                    </SelectItem>
                    <SelectItem value="restore">
                        {$t('tags.restore')}
                    </SelectItem>
                </SelectContent>
            </Select>

            {#if action === 'category'}
                <Select bind:value={bulkCategory}>
                    <SelectTrigger
                        class="w-full sm:w-48"
                        aria-label={$t('tags.category_column')}
                    >
                        {categories.find((item) => item.value === bulkCategory)
                            ?.label ?? bulkCategory}
                    </SelectTrigger>
                    <SelectContent>
                        {#each categories as item (item.value)}
                            <SelectItem value={item.value}>
                                {item.label}
                            </SelectItem>
                        {/each}
                    </SelectContent>
                </Select>
            {/if}

            <Button onclick={applyBulk} loading={processing}>
                {$t('common.apply')}
            </Button>

            <Button
                variant="outline"
                onclick={() => {
                    selected = [];
                    bulkError = null;
                }}
            >
                {$t('tags.bulk_clear')}
            </Button>

            {#if bulkError}
                <p
                    class="text-destructive w-full text-sm"
                    role="alert"
                    data-slot="tags-bulk-error"
                >
                    {bulkError}
                </p>
            {/if}
        </div>
    {/if}

    {#if tags.data.length === 0}
        <p class="text-muted-foreground text-sm">{$t('tags.tags_empty')}</p>
    {:else}
        <div class="overflow-x-auto rounded-lg border">
            <table class="w-full text-sm">
                <thead class="bg-muted/50 text-left">
                    <tr>
                        {#if can.manage_tags}
                            <th scope="col" class="w-10 p-2">
                                <Checkbox
                                    checked={allSelected}
                                    aria-label={$t('tags.bulk_select_all')}
                                    onclick={toggleAll}
                                />
                            </th>
                        {/if}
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
                            {#if can.manage_tags}
                                <td class="p-2">
                                    <Checkbox
                                        checked={selected.includes(tag.id)}
                                        aria-label={$t('tags.bulk_select_row', {
                                            name: tag.name,
                                        })}
                                        onclick={() => toggle(tag.id)}
                                    />
                                </td>
                            {/if}
                            <td class="p-2">
                                {#if tag.trashed}
                                    <!-- Удалённый тег недоступен по ссылке (404),
                                         поэтому имя — текстом; вернуть можно
                                         массовой операцией «Восстановить». -->
                                    {tag.name}
                                    <span class="text-muted-foreground text-xs">
                                        ({$t('tags.deleted_mark')})
                                    </span>
                                {:else}
                                    <Link
                                        href={`/tags/${tag.slug}`}
                                        class="hover:underline"
                                    >
                                        {tag.name}
                                    </Link>
                                {/if}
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
                                {#if tag.is_protected}
                                    <span
                                        class="text-muted-foreground text-xs"
                                        title={$t('tags.protected_hint')}
                                    >
                                        ({$t('tags.bulk_protected_mark')})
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
                                {#if can.manage_tags && !tag.trashed}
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

{#if can.manage_tags}
    <ConfirmDialog
        open={confirmDelete}
        title={$t('tags.bulk_confirm_title')}
        description={$t('tags.bulk_confirm_delete', { count: selectedCount })}
        confirmLabel={$t('tags.delete_tag')}
        {processing}
        onconfirm={confirmDeleteAction}
        oncancel={() => (confirmDelete = false)}
    />
{/if}
