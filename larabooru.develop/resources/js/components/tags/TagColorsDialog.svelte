<script lang="ts">
    import { Button } from '@/components/ui/button';
    import {
        Dialog,
        DialogContent,
        DialogDescription,
        DialogTitle,
        DialogTrigger,
    } from '@/components/ui/dialog';
    import TagColorsPanel from '@/components/tags/TagColorsPanel.svelte';
    import { t } from '@/stores/locale';

    /**
     * Диалог «Цвета групп тегов» (только админ): вызывается кнопкой из шапки
     * страницы тегов, чтобы не занимать место под таблицей.
     */
    let {
        categories,
        colors,
    }: {
        categories: { value: string; label: string }[];
        colors: Record<string, string>;
    } = $props();
</script>

<Dialog>
    <DialogTrigger asChild>
        {#snippet children(props)}
            <Button
                variant="outline"
                size="sm"
                data-test="tag-colors-open"
                {...props}
            >
                {$t('tags.colors_title')}
            </Button>
        {/snippet}
    </DialogTrigger>

    <DialogContent class="sm:max-w-[720px]">
        <div class="grid gap-1">
            <DialogTitle>{$t('tags.colors_title')}</DialogTitle>
            <DialogDescription>{$t('tags.colors_hint')}</DialogDescription>
        </div>

        <TagColorsPanel {categories} {colors} />
    </DialogContent>
</Dialog>
