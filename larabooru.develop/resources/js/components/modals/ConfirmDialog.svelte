<script lang="ts">
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
    } from '@/components/ui/dialog';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';

    /**
     * Подтверждение опасного действия или закрытия с несохранёнными
     * изменениями. Отдельный диалог, чтобы не смешивать с формой.
     */
    let {
        open = false,
        title,
        description,
        confirmLabel,
        cancelLabel,
        variant = 'destructive',
        processing = false,
        onconfirm,
        oncancel,
    }: {
        open?: boolean;
        title: string;
        description?: string;
        confirmLabel: string;
        cancelLabel?: string;
        variant?: 'default' | 'destructive';
        processing?: boolean;
        onconfirm: () => void;
        oncancel: () => void;
    } = $props();
</script>

<Dialog {open} onOpenChange={(value) => !value && oncancel()}>
    <DialogContent class="sm:max-w-[440px]">
        <DialogTitle>{title}</DialogTitle>

        {#if description}
            <DialogDescription>{description}</DialogDescription>
        {/if}

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <Button
                type="button"
                variant="outline"
                disabled={processing}
                onclick={oncancel}
            >
                {cancelLabel ?? $t('common.cancel')}
            </Button>
            <Button
                type="button"
                {variant}
                loading={processing}
                onclick={onconfirm}
            >
                {confirmLabel}
            </Button>
        </div>
    </DialogContent>
</Dialog>
