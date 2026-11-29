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

<TabsPrimitive.Trigger
    {value}
    data-slot="tabs-trigger"
    class={cn(
        'data-[state=active]:bg-background dark:data-[state=active]:text-foreground focus-visible:border-ring focus-visible:ring-ring focus-visible:outline-ring dark:data-[state=active]:border-input dark:data-[state=active]:bg-input/30 text-foreground dark:text-muted-foreground inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-md border border-transparent px-2 py-1 text-sm font-medium whitespace-nowrap transition-[color,box-shadow] motion-reduce:transition-none focus-visible:ring-[3px] focus-visible:outline-1 disabled:pointer-events-none disabled:opacity-50 data-[state=active]:shadow-sm [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*=size-])]:size-4',
        className,
    )}
    {...rest}
>
    {@render children?.()}
</TabsPrimitive.Trigger>
