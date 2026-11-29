<script lang="ts">
    import { cn } from '@/lib/utils';
    import type { DataTableColumn } from '@/types/table';
    import type { Snippet } from 'svelte';

    let {
        row,
        columns,
        cell,
        class: className = '',
    }: {
        row: Record<string, unknown>;
        columns: DataTableColumn[];
        /** Кастомный рендер ячейки: `{#snippet cell({ row, column })}…{/snippet}`. */
        cell?: Snippet<
            [{ row: Record<string, unknown>; column: DataTableColumn }]
        >;
        class?: string;
    } = $props();
</script>

<tr
    data-slot="data-table-row"
    class={cn(
        'hover:bg-muted/50 border-b transition-colors motion-reduce:transition-none',
        className,
    )}
>
    {#each columns as column (column.key)}
        <td class={cn('px-3 py-2 align-middle', column.class)}>
            {#if cell}
                {@render cell({ row, column })}
            {:else}
                {row[column.key] ?? ''}
            {/if}
        </td>
    {/each}
</tr>
