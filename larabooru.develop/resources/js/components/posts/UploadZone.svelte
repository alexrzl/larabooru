<script lang="ts">
    import { formatBytes } from '@/lib/format';
    import { t } from '@/stores/locale';

    /**
     * Зона загрузки файла в модалке поста.
     *
     * F14: Space прокручивал страницу (нет `preventDefault`), рамка мигала при
     * движении мыши над превью (нет счётчика `dragenter`/`dragleave`), файл
     * сверх лимита принимался и падал 422 только после полной отправки,
     * `URL.createObjectURL` не освобождался при закрытии окна, а превью
     * с плеером лежало внутри `role="button"` (вложенные интерактивы).
     */
    let {
        accept = '',
        onFile,
        /** Лимиты в байтах (из настроек медиа на сервере). */
        maxImageBytes = null,
        maxVideoBytes = null,
        /** Текст ошибки показывает родитель (модалка), зоне он нужен для aria. */
        errorId,
        onError,
    }: {
        accept?: string;
        onFile: (file: File | null) => void;
        maxImageBytes?: number | null;
        maxVideoBytes?: number | null;
        errorId?: string;
        onError?: (message: string) => void;
    } = $props();

    let dragging = $state(false);
    /** Глубина drag (dragenter/dragleave всплывают от детей) — иначе рамка мигает. */
    let dragDepth = $state(0);
    let input = $state<HTMLInputElement | null>(null);
    let previewUrl = $state<string | null>(null);
    let selected = $state<File | null>(null);

    const isVideo = $derived(selected?.type.startsWith('video/') ?? false);

    function releasePreview(): void {
        if (previewUrl !== null) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }
    }

    function clear(): void {
        selected = null;
        releasePreview();
        onFile(null);
    }

    function choose(files: FileList | null): void {
        const file = files?.[0] ?? null;

        if (file === null) {
            clear();

            return;
        }

        // Лимит проверяем до отправки: иначе 500 МБ уходят целиком и падают 422.
        const video = file.type.startsWith('video/');
        const limit = video ? maxVideoBytes : maxImageBytes;

        if (limit !== null && limit > 0 && file.size > limit) {
            onError?.(
                $t('posts.upload_too_large', { size: formatBytes(limit) }),
            );
            clear();

            return;
        }

        releasePreview();
        selected = file;
        previewUrl = URL.createObjectURL(file);
        onFile(file);
    }

    function openPicker(): void {
        input?.click();
    }

    function onKeydown(event: KeyboardEvent): void {
        if (event.key === 'Enter' || event.key === ' ') {
            // Space иначе прокручивает страницу (F14).
            event.preventDefault();
            openPicker();
        }
    }

    function onDragEnter(event: DragEvent): void {
        event.preventDefault();
        dragDepth += 1;
        dragging = true;
    }

    function onDragOver(event: DragEvent): void {
        event.preventDefault();
    }

    function onDragLeave(event: DragEvent): void {
        event.preventDefault();
        dragDepth = Math.max(0, dragDepth - 1);
        dragging = dragDepth > 0;
    }

    function onDrop(event: DragEvent): void {
        event.preventDefault();
        dragDepth = 0;
        dragging = false;
        choose(event.dataTransfer?.files ?? null);
    }

    // Blob-URL освобождаем при уничтожении компонента (закрытие модалки),
    // а не только при следующем выборе файла.
    $effect(() => {
        return () => {
            if (previewUrl !== null) {
                URL.revokeObjectURL(previewUrl);
            }
        };
    });
</script>

<div class="flex flex-col gap-3">
    <div
        class="hover:border-primary/60 flex cursor-pointer flex-col items-center justify-center gap-3 rounded-xl border-2 border-dashed border-sidebar-border p-8 text-center transition-colors motion-reduce:transition-none"
        class:border-primary={dragging}
        role="button"
        tabindex="0"
        aria-describedby={errorId}
        onclick={openPicker}
        onkeydown={onKeydown}
        ondragenter={onDragEnter}
        ondragover={onDragOver}
        ondragleave={onDragLeave}
        ondrop={onDrop}
    >
        <input
            bind:this={input}
            type="file"
            class="hidden"
            {accept}
            onchange={(event) => choose(event.currentTarget.files)}
        />

        <p class="text-muted-foreground text-sm">
            {$t('posts.upload_drop_hint')}
        </p>
    </div>

    <!-- Превью — вне `role="button"`: у видео есть свои элементы управления. -->
    {#if previewUrl}
        <div class="flex flex-col items-center gap-2">
            {#if isVideo}
                <!-- svelte-ignore a11y_media_has_caption (превью локального файла) -->
                <video
                    src={previewUrl}
                    class="max-h-64 max-w-full rounded-lg h-auto"
                    controls
                ></video>
            {:else}
                <img
                    src={previewUrl}
                    alt={$t('common.preview')}
                    class="max-h-64 max-w-full rounded-lg"
                />
            {/if}
            <p class="text-muted-foreground text-sm">{selected?.name}</p>
        </div>
    {/if}
</div>
