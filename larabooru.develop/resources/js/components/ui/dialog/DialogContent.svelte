<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import XIcon from '@lucide/svelte/icons/x';
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import type { Snippet } from 'svelte';

    let {
        class: className = '',
        showClose = true,
        children,
    }: {
        class?: string;
        /** Скрыть штатную кнопку закрытия (например, в полноэкранном viewer). */
        showClose?: boolean;
        children?: Snippet;
    } = $props();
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
        <!-- Кнопка закрытия есть у всех диалогов: иначе на тач-экранах
             единственным способом закрыть окно остаётся клик по подложке.
             Полноэкранный viewer рисует свою кнопку в toolbar. -->
        {#if showClose}
            <DialogPrimitive.Close
                class="ring-offset-background focus:ring-ring absolute top-3 right-3 flex size-11 items-center justify-center rounded-sm opacity-70 transition-opacity motion-reduce:transition-none hover:opacity-100 focus:ring-2 focus:ring-offset-2 focus:outline-none"
                aria-label={$t('common.close')}
                data-test="dialog-close"
            >
                <XIcon class="size-4" />
            </DialogPrimitive.Close>
        {/if}

        {@render children?.()}
    </DialogPrimitive.Content>
</DialogPrimitive.Portal>
