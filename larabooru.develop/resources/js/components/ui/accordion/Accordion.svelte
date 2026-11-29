<script lang="ts">
    import { Accordion as AccordionPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    /**
     * Аккордеон (обёртка над bits-ui, variant `multiple`).
     *
     * Нужен для групп тегов в сайдбаре: несколько секций открыты одновременно,
     * каждая сворачивается независимо. Даёт `aria-expanded`/`aria-controls`,
     * `role="region"` у контента и клавиатуру (Enter/Space, стрелки).
     */
    let {
        value = $bindable<string[]>([]),
        class: className = '',
        children,
        ...rest
    }: {
        value?: string[];
        class?: string;
        children?: Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<AccordionPrimitive.Root
    type="multiple"
    bind:value
    data-slot="accordion"
    class={cn('flex flex-col', className)}
    {...rest}
>
    {@render children?.()}
</AccordionPrimitive.Root>
