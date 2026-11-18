<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<DialogPrimitive.Description class={cn('text-muted-foreground text-sm', className)}>
    {@render children?.()}
</DialogPrimitive.Description>
