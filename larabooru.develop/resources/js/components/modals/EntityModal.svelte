<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';
    import type { Snippet } from 'svelte';
    import ConfirmDialog from '@/components/modals/ConfirmDialog.svelte';

    /**
     * Общая обёртка модальных форм (макет согласован 2026-11-26).
     *
     * Даёт: размеры S/M/L/XL, шапку (заголовок + подзаголовок + закрытие),
     * прокручиваемое тело, футер с «Отмена/Сохранить», состояние отправки
     * и защиту от потери несохранённых изменений. На экранах < 640px окно
     * превращается в лист, прижатый к низу.
     *
     * Форма остаётся в `children` (у каждой свой `useForm`), а кнопка отправки
     * в футере ссылается на неё через `form={formId}` — так кнопка всегда
     * видна, даже если тело прокручивается.
     *
     * `open` контролируется снаружи (окно живёт, пока страница показывает
     * `?modal=…`): ESC и клик по подложке не закрывают его напрямую, а проходят
     * через `requestClose()` — иначе bits-ui закрывал окно в обход dirty-guard.
     */
    type Size = 'sm' | 'md' | 'lg' | 'xl';

    let {
        open = true,
        onclose,
        title,
        subtitle,
        size = 'md',
        processing = false,
        dirty = false,
        submitLabel,
        formId,
        danger,
        children,
    }: {
        open?: boolean;
        onclose: () => void;
        title: string;
        subtitle?: string;
        size?: Size;
        processing?: boolean;
        dirty?: boolean;
        submitLabel?: string;
        formId: string;
        danger?: Snippet;
        children?: Snippet;
    } = $props();

    let confirmClose = $state(false);

    // bits-ui хранит собственное состояние `open` и при ESC/клике по подложке
    // закрывает окно до нашего обработчика. Держим его синхронно: если закрытие
    // отменено (есть изменения или идёт отправка) — возвращаем окно.
    // Окно всегда открыто при монтировании: `open` — стартовое значение.
    // svelte-ignore state_referenced_locally
    let dialogOpen = $state(open);

    const widths: Record<Size, string> = {
        sm: 'sm:max-w-[480px]',
        md: 'sm:max-w-[560px]',
        lg: 'sm:max-w-[720px]',
        xl: 'sm:max-w-[900px]',
    };

    function requestClose(): void {
        if (processing) {
            dialogOpen = true;

            return;
        }

        if (dirty) {
            confirmClose = true;
            dialogOpen = true;

            return;
        }

        dialogOpen = false;
        onclose();
    }

    function confirmDiscard(): void {
        confirmClose = false;
        dialogOpen = false;
        onclose();
    }
</script>

<DialogPrimitive.Root
    bind:open={dialogOpen}
    onOpenChange={(value) => !value && requestClose()}
>
    <DialogPrimitive.Portal>
        <DialogPrimitive.Overlay class="fixed inset-0 z-50 bg-black/50" />

        <DialogPrimitive.Content
            class={[
                'bg-background fixed top-1/2 left-1/2 z-50 flex max-h-[92dvh] w-full -translate-x-1/2 -translate-y-1/2',
                'flex-col gap-0 overflow-hidden rounded-lg border p-0 shadow-lg',
                'max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:max-w-none max-sm:translate-x-0',
                'max-sm:translate-y-0 max-sm:rounded-t-2xl max-sm:rounded-b-none',
                widths[size],
            ].join(' ')}
        >
            <header
                class="flex items-start justify-between gap-4 border-b px-5 pt-4 pb-3"
            >
                <div class="grid gap-1">
                    <DialogTitle class="text-base">{title}</DialogTitle>
                    {#if subtitle}
                        <DialogDescription>{subtitle}</DialogDescription>
                    {/if}
                </div>

                <button
                    type="button"
                    class="text-muted-foreground hover:bg-accent -mt-0.5 -mr-1 rounded-md p-1 disabled:opacity-50"
                    aria-label={$t('common.close')}
                    disabled={processing}
                    onclick={requestClose}
                >
                    ✕
                </button>
            </header>

            <div class="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                {@render children?.()}
            </div>

            <footer
                class="bg-muted/40 flex items-center justify-end gap-2 border-t px-5 py-3"
            >
                {#if danger}
                    <div class="mr-auto">{@render danger()}</div>
                {/if}

                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onclick={requestClose}
                >
                    {$t('common.cancel')}
                </Button>

                <Button
                    type="submit"
                    form={formId}
                    loading={processing}
                    disabled={processing}
                >
                    {submitLabel ?? $t('common.save')}
                </Button>
            </footer>
        </DialogPrimitive.Content>
    </DialogPrimitive.Portal>
</DialogPrimitive.Root>

<ConfirmDialog
    open={confirmClose}
    title={$t('common.unsaved_changes')}
    description={$t('common.unsaved_changes_hint')}
    confirmLabel={$t('common.discard_changes')}
    cancelLabel={$t('common.keep_editing')}
    oncancel={() => (confirmClose = false)}
    onconfirm={confirmDiscard}
/>
