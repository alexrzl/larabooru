<script lang="ts">
    import { Accordion as AccordionPrimitive } from 'bits-ui';
    import type { Snippet } from 'svelte';
    import { cn } from '@/lib/utils';

    /**
     * Тело секции. Анимация — готовые утилиты `tw-animate-css`
     * (`animate-accordion-down/up`), высоту они берут из
     * `--bits-accordion-content-height`, который выставляет bits-ui.
     * `motion-reduce:animate-none` — при `prefers-reduced-motion` мгновенно.
     */
    let {
        class: className = '',
        children,
        ...rest
    }: {
        class?: string;
        children?: Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<AccordionPrimitive.Content
    data-slot="accordion-content"
    class={cn(
        'overflow-hidden data-[state=closed]:animate-accordion-up data-[state=open]:animate-accordion-down [animation-duration:150ms] motion-reduce:animate-none',
        className,
    )}
    {...rest}
>
    {@render children?.()}
</AccordionPrimitive.Content>
