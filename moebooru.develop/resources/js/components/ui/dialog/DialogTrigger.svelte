<script lang="ts">
    import type { Snippet } from 'svelte';
    import { getContext } from 'svelte';
    import { DIALOG_CONTEXT, type DialogContext } from './context';

    let { asChild = false, children }: { asChild?: boolean; children?: Snippet<[Record<string, unknown>]> } = $props();

    const { setOpen, open } = getContext<DialogContext>(DIALOG_CONTEXT);

    const handleClick = () => setOpen(true);
</script>

{#if asChild}
    <!-- ВАЖНО: ключ события — в нижнем регистре (`onclick`). Svelte 5 разбирает
         спред как `key.slice(2)`, поэтому `onClick` повесил бы слушатель на
         несуществующее событие `Click` и триггер молча не работал бы. -->
    {@render children?.({ onclick: handleClick, 'aria-expanded': open() })}
{:else}
    <button type="button" onclick={handleClick} aria-expanded={open()}>
        {@render children?.({})}
    </button>
{/if}
