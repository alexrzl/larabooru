<script lang="ts">
    import { t } from '@/stores/locale';

    let {
        accept = '',
        onFile,
    }: { accept?: string; onFile: (file: File | null) => void } = $props();

    let dragging = $state(false);
    let input = $state<HTMLInputElement | null>(null);
    let previewUrl = $state<string | null>(null);
    let selected = $state<File | null>(null);

    const isVideo = $derived(selected?.type.startsWith('video/') ?? false);

    function choose(files: FileList | null): void {
        const file = files?.[0] ?? null;
        selected = file;

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = file ? URL.createObjectURL(file) : null;
        onFile(file);
    }

    function drop(event: DragEvent): void {
        event.preventDefault();
        dragging = false;
        choose(event.dataTransfer?.files ?? null);
    }
</script>

<div
    class="flex cursor-pointer flex-col items-center justify-center gap-3 rounded-xl border-2 border-dashed border-sidebar-border p-8 text-center transition-colors hover:border-primary/60"
    class:border-primary={dragging}
    role="button"
    tabindex="0"
    onclick={() => input?.click()}
    onkeydown={(event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            input?.click();
        }
    }}
    ondragover={(event) => {
        event.preventDefault();
        dragging = true;
    }}
    ondragleave={() => (dragging = false)}
    ondrop={drop}
>
    <input
        bind:this={input}
        type="file"
        class="hidden"
        {accept}
        onchange={(event) => choose(event.currentTarget.files)}
    />

    {#if previewUrl}
        {#if isVideo}
            <!-- svelte-ignore a11y_media_has_caption (превью локального файла) -->
            <video src={previewUrl} class="max-h-64 rounded-lg" controls
            ></video>
        {:else}
            <img
                src={previewUrl}
                alt={$t('common.preview')}
                class="max-h-64 rounded-lg"
            />
        {/if}
        <p class="text-sm text-muted-foreground">{selected?.name}</p>
    {:else}
        <p class="text-sm text-muted-foreground">
            {$t('posts.upload_drop_hint')}
        </p>
    {/if}
</div>
