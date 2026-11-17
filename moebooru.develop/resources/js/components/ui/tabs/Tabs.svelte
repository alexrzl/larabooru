<script lang="ts">
    import { Tabs as TabsPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

    let {
        value = $bindable(''),
        class: className = '',
        children,
        ...rest
    }: {
        value?: string;
        class?: string;
        children?: Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<TabsPrimitive.Root
    bind:value
    data-slot="tabs"
    class={cn('flex flex-col gap-2', className)}
    {...rest}
>
    {@render children?.()}
</TabsPrimitive.Root>
