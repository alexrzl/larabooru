<script lang="ts">
    import { RadioGroup as RadioGroupPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';

    let {
        value = $bindable(''),
        class: className = '',
        children,
        ...rest
    }: {
        value?: string;
        class?: string;
        children?: import('svelte').Snippet;
        [key: string]: unknown;
    } = $props();
</script>

<RadioGroupPrimitive.Root
    bind:value
    data-slot="radio-group"
    class={cn('grid gap-2', className)}
    {...rest}
>
    {@render children?.()}
</RadioGroupPrimitive.Root>
