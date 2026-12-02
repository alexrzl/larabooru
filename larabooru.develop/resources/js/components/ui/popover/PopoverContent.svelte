<script lang="ts">
    import { Popover as PopoverPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    let {
        class: className = '',
        align = 'start',
        sideOffset = 6,
        children,
        ...rest
    }: {
        class?: string;
        align?: 'start' | 'center' | 'end';
        sideOffset?: number;
        children?: Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<!-- Портал в `document.body`: поповер выходит из потока и не обрезается
     `overflow` контейнера (блок информации о посте). `...rest` — для
     `data-test`/`aria-*` на содержимом. -->
<PopoverPrimitive.Portal>
    <PopoverPrimitive.Content
        {...rest}
        {align}
        {sideOffset}
        class={cn(
            'bg-popover text-popover-foreground z-50 max-h-80 w-72 overflow-y-auto rounded-md border p-3 shadow-md outline-none',
            className,
        )}
    >
        {@render children?.()}
    </PopoverPrimitive.Content>
</PopoverPrimitive.Portal>
