<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';

    let {
        asChild = false,
        children,
    }: {
        asChild?: boolean;
        children?: Snippet<[Record<string, unknown>]>;
    } = $props();
</script>

{#if asChild}
    <!-- `child`-снипет bits-ui отдаёт готовые пропсы (onclick в нижнем регистре,
         aria-expanded, data-state). Прокидываем их в снипет потребителя — это и
         есть локальный `asChild`. -->
    <DialogPrimitive.Trigger>
        {#snippet child({ props })}
            {@render children?.(props)}
        {/snippet}
    </DialogPrimitive.Trigger>
{:else}
    <DialogPrimitive.Trigger>
        {@render children?.({})}
    </DialogPrimitive.Trigger>
{/if}
