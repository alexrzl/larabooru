<script lang="ts">
    import { Accordion as AccordionPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let {
        value,
        class: className = '',
        children,
        ...rest
    }: {
        value: string;
        class?: string;
        children?: Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<AccordionPrimitive.Item
    {value}
    data-slot="accordion-item"
    class={cn('border-b', className)}
    {...rest}
>
    {@render children?.()}
</AccordionPrimitive.Item>
