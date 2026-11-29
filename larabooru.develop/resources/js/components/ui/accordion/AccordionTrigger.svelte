<script lang="ts">
    import { Accordion as AccordionPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    /**
     * Заголовок группы: вся строка — кнопка. `data-state="open|closed"` ставит
     * bits-ui, поэтому шеврон в дочернем слоте поворачивается через
     * `group-data-[state=open]` (класс `group` висит на самой кнопке).
     */
    let {
        class: className = '',
        children,
        ...rest
    }: {
        class?: string;
        children?: Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<AccordionPrimitive.Trigger
    data-slot="accordion-trigger"
    class={cn(
        'group flex w-full items-center gap-1 text-left outline-none transition-colors motion-reduce:transition-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1 disabled:opacity-50',
        className,
    )}
    {...rest}
>
    {@render children?.()}
</AccordionPrimitive.Trigger>
