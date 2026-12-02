<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    /**
     * Триггер диалога.
     *
     * F18 (волна 4): раньше компонент не принимал `class` и `...rest`, поэтому
     * `<DialogTrigger class="…" data-test="…">` компилировался, но атрибуты
     * никуда не попадали, а `disabled` не отключал открытие. Теперь класс
     * мёржится с классом bits-ui, остальные атрибуты пробрасываются примитиву.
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
    <!-- `child`-снипет bits-ui отдаёт готовые пропсы (onclick в нижнем регистре,
         aria-expanded, data-state). Прокидываем их в снипет потребителя — это и
         есть локальный `asChild`.
         `class` добавляем только когда его есть что мержить: пустая строка из
         `cn('')` перекрыла бы класс самой кнопки (спред идёт после `class`). -->
    <DialogPrimitive.Trigger>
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
    </DialogPrimitive.Trigger>
{:else}
    <DialogPrimitive.Trigger {...rest} class={className}>
        {@render children?.({})}
    </DialogPrimitive.Trigger>
{/if}
