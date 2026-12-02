<script lang="ts">
    import { Popover as PopoverPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    /**
     * Триггер поповера.
     *
     * Повторяет соглашение `DialogTrigger` (F18): `asChild` + проброс `class` и
     * `...rest`, чтобы `<PopoverTrigger asChild>` с обёрткой-кнопкой получала
     * готовые `aria-expanded`, `aria-controls` и `onclick` в нижнем регистре.
     *
     * Класс добавляется в набор пропсов только когда его есть что мержить:
     * пустая строка из `cn('')` перекрыла бы класс самой кнопки (спред идёт
     * после статического `class`).
     */
    let {
        asChild = false,
        class: className = '',
        children,
        ...rest
    }: {
        asChild?: boolean;
        class?: string;
        children?: Snippet<[Record<string, unknown>]>;
        [key: string]: unknown;
    } = $props();
</script>

{#if asChild}
    <PopoverPrimitive.Trigger>
        {#snippet child({ props })}
            {@render children?.({
                ...props,
                ...rest,
                ...(className || props.class
                    ? {
                          class: cn(
                              className,
                              typeof props.class === 'string'
                                  ? props.class
                                  : undefined,
                          ),
                      }
                    : {}),
            })}
        {/snippet}
    </PopoverPrimitive.Trigger>
{:else}
    <PopoverPrimitive.Trigger {...rest} class={className}>
        {@render children?.({})}
    </PopoverPrimitive.Trigger>
{/if}
