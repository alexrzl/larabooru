<script lang="ts">
    import { cn } from '@/lib/utils';
    import DataTableRow from './DataTableRow.svelte';
    import { EmptyState } from '@/components/ui/empty-state';
    import type { DataTableColumn } from '@/types/table';
    import type { Snippet } from 'svelte';

    let {
        columns,
        rows,
        caption,
        emptyTitle,
        emptyDescription,
        emptyAction,
        cell,
        rowKey = 'id',
        class: className = '',
    }: {
        columns: DataTableColumn[];
        rows: Record<string, unknown>[];
        caption?: string;
        /** Заголовок пустого состояния (если строк нет). */
        emptyTitle?: string;
        emptyDescription?: string;
        emptyAction?: Snippet;
        /** Кастомный рендер ячейки (прокидывается в `DataTableRow`). */
        cell?: Snippet<
            [{ row: Record<string, unknown>; column: DataTableColumn }]
        >;
        /**
         * Поле-идентификатор строки для `{#each … (key)}` (V10): ключ по индексу
         * ломал identity при сортировке/фильтрации. Нет поля — падаем на индекс.
         */
        rowKey?: string;
        class?: string;
    } = $props();

    const rowIdentity = (row: Record<string, unknown>, index: number): string =>
        String(row[rowKey] ?? row.id ?? index);
</script>

<div
    data-slot="data-table"
    class={cn('w-full overflow-x-auto rounded-lg border', className)}
>
    {#if rows.length === 0 && emptyTitle}
        <EmptyState
            title={emptyTitle}
            description={emptyDescription}
            action={emptyAction}
            class="border-0"
        />
    {:else}
        <table class="w-full caption-bottom text-sm">
            {#if caption}
                <caption class="text-muted-foreground mt-2 text-xs">
                    {caption}
                </caption>
            {/if}

            <thead>
                <tr class="bg-muted/50 border-b">
                    {#each columns as column (column.key)}
                        <th
                            scope="col"
                            class={cn(
                                'text-muted-foreground h-9 px-3 text-left align-middle text-xs font-medium',
                                column.class,
                            )}
                        >
                            {column.label}
                        </th>
                    {/each}
                </tr>
            </thead>

            <tbody>
                {#each rows as row, index (rowIdentity(row, index))}
                    <DataTableRow {row} {columns} {cell} />
                {/each}
            </tbody>
        </table>
    {/if}
</div>
