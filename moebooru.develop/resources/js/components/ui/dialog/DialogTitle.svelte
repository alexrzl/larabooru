<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<!-- bits-ui Title проставляет `id`, который Content использует в aria-labelledby. -->
<DialogPrimitive.Title
    class={cn('text-lg leading-none font-semibold tracking-tight', className)}
>
    {@render children?.()}
</DialogPrimitive.Title>
