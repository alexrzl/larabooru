<script lang="ts">
    import type { Snippet } from 'svelte';
    import { getContext } from 'svelte';
    import { cn } from '@/lib/utils';
    import { DROPDOWN_MENU_CONTEXT, type DropdownMenuContext } from './context';

    type TriggerProps = {
        onclick?: (event: MouseEvent) => void;
        'aria-expanded'?: boolean;
        'aria-haspopup'?: 'menu';
        'data-state'?: 'open' | 'closed';
        [key: string]: unknown;
    };

    /**
     * F18 (волна 4): `class` и `...rest` больше не теряются, `disabled`
     * действительно не даёт открыть меню.
     */
    let {
        asChild = false,
        class: className = '',
        disabled = false,
        children,
        ...rest
    }: {
        asChild?: boolean;
        class?: string;
        disabled?: boolean;
        children?: Snippet<[TriggerProps]>;
        [key: string]: unknown;
    } = $props();

    const { open, setOpen } = getContext<DropdownMenuContext>(DROPDOWN_MENU_CONTEXT);

    const handleClick = () => {
        if (!disabled) {
            setOpen(!open());
        }
    };
</script>

{#if asChild}
    {@render children?.({
        onclick: handleClick,
        'aria-expanded': open(),
        'aria-haspopup': 'menu',
        'data-state': open() ? 'open' : 'closed',
        ...rest,
        class: cn(className, typeof rest.class === 'string' ? rest.class : undefined),
    })}
{:else}
    <button
        type="button"
        {...rest}
        class={className}
        {disabled}
        onclick={handleClick}
        aria-expanded={open()}
        aria-haspopup="menu"
        data-state={open() ? 'open' : 'closed'}
    >
        {@render children?.({})}
    </button>
{/if}
