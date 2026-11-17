<script lang="ts">
    import { Tabs as TabsPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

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

<TabsPrimitive.Content
    {value}
    data-slot="tabs-content"
    class={cn('flex-1 outline-none', className)}
    {...rest}
>
    {@render children?.()}
</TabsPrimitive.Content>
