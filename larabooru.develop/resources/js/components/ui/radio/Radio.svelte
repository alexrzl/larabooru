<script lang="ts">
    import { RadioGroup as RadioGroupPrimitive } from 'bits-ui';
    import { cn } from '@/lib/utils';

    let {
        value,
        label,
        description,
        disabled = false,
        class: className = '',
        id,
    }: {
        value: string;
        label?: string;
        description?: string;
        disabled?: boolean;
        class?: string;
        id?: string;
    } = $props();
</script>

<label
    class={cn(
        'flex min-h-11 items-start gap-2 text-sm leading-none',
        disabled ? 'cursor-not-allowed opacity-50' : 'cursor-pointer',
        className,
    )}
>
    <RadioGroupPrimitive.Item
        {value}
        {disabled}
        {id}
        data-slot="radio"
        class="border-input text-primary focus-visible:border-ring focus-visible:ring-ring aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive dark:bg-input/30 aspect-square size-4 shrink-0 rounded-full border shadow-xs transition-[color,box-shadow] motion-reduce:transition-none outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50 data-[state=checked]:border-primary"
    >
        {#snippet children({ checked })}
            {#if checked}
                <span
                    data-slot="radio-indicator"
                    class="bg-primary absolute top-1/2 left-1/2 size-2 -translate-x-1/2 -translate-y-1/2 rounded-full"
                ></span>
            {/if}
        {/snippet}
    </RadioGroupPrimitive.Item>

    {#if label || description}
        <span class="grid gap-1">
            {#if label}<span>{label}</span>{/if}
            {#if description}
                <span class="text-muted-foreground text-xs">{description}</span>
            {/if}
        </span>
    {/if}
</label>
