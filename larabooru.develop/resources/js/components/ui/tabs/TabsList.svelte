<script lang="ts">
    import { Tabs as TabsPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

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

<TabsPrimitive.List
    data-slot="tabs-list"
    class={cn(
        'bg-muted text-muted-foreground inline-flex min-h-11 w-fit items-center justify-center rounded-lg p-[3px]',
        className,
    )}
    {...rest}
>
    {@render children?.()}
</TabsPrimitive.List>
