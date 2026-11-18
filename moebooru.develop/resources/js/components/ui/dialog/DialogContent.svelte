<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';
    import type { Snippet } from 'svelte';

    let { class: className = '', children }: { class?: string; children?: Snippet } = $props();
</script>

<!-- Портальный слой: разметка уезжает в `document.body`, ESC/клик по подложке/
     focus trap/блокировка прокрутки — из bits-ui (см. DialogContent примитива). -->
<DialogPrimitive.Portal>
    <DialogPrimitive.Overlay class="fixed inset-0 z-50 bg-black/50" />

    <DialogPrimitive.Content
        class={cn(
            'bg-background fixed top-1/2 left-1/2 z-50 grid w-full max-w-lg -translate-x-1/2 -translate-y-1/2 gap-4 rounded-lg border p-6 shadow-lg',
            className,
        )}
    >
        {@render children?.()}
    </DialogPrimitive.Content>
</DialogPrimitive.Portal>
