<script lang="ts">
    import { Popover as PopoverPrimitive } from 'bits-ui';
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
     содержимого — EscapeLayer (закрытие по ESC), FocusScope, DismissibleLayer
     (клик снаружи). В отличие от диалога, фокус-ловушки и блокировки прокрутки
     нет: поповер не модальный. -->
<PopoverPrimitive.Root bind:open {onOpenChange}>
    {@render children?.()}
</PopoverPrimitive.Root>
