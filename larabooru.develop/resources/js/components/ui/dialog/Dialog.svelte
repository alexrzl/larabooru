<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        open = $bindable(false),
        onOpenChange,
        children,
    }: {
        open?: boolean;
        onOpenChange?: (value: boolean) => void;
        children?: Snippet;
    } = $props();
</script>

<!-- Root на примитивах bits-ui: контекст, `open`/`onOpenChange` и слои для
     содержимого — EscapeLayer (закрытие по ESC), FocusScope (focus trap),
     ScrollLock и DismissibleLayer (клик по подложке). -->
<DialogPrimitive.Root bind:open {onOpenChange}>
    {@render children?.()}
</DialogPrimitive.Root>
