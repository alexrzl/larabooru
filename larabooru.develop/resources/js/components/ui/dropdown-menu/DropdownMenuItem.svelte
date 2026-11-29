<script lang="ts">
    import type { Snippet } from 'svelte';
    import { getContext } from 'svelte';
    import { cn } from '@/lib/utils';
    import { DROPDOWN_MENU_CONTEXT, type DropdownMenuContext } from './context';

    type AsChildProps = {
        class?: string;
        onclick?: () => void;
        role?: 'menuitem';
        [key: string]: any;
    };

    let {
        asChild = false,
        class: className = '',
        children,
    }: {
        asChild?: boolean;
        class?: string;
        children?: Snippet<[AsChildProps]>;
    } = $props();

    const { setOpen } = getContext<DropdownMenuContext>(DROPDOWN_MENU_CONTEXT);

    const handleClick = () => setOpen(false);

    const classes = () =>
        cn(
            'flex w-full cursor-pointer select-none items-center rounded-sm px-2 py-1.5 text-sm outline-none hover:bg-accent hover:text-accent-foreground',
            className,
        );
</script>

{#if asChild}
    <!-- Событие в нижнем регистре: `onClick` Svelte 5 превратил бы в событие `Click` (см. DialogTrigger).
         `role` прокидываем в пункт: `asChild` рендерит разметку вызывающего (V13). -->
    {@render children?.({ class: classes(), onclick: handleClick, role: 'menuitem' })}
{:else}
    <button type="button" role="menuitem" class={classes()} onclick={handleClick}>
        {@render children?.({})}
    </button>
{/if}
