<script lang="ts">
    import { cn } from '@/lib/utils';
    import InputError from '@/components/InputError.svelte';
    import { Label } from '@/components/ui/label';
    import type { Snippet } from 'svelte';

    let {
        label,
        for: htmlFor,
        hint,
        error,
        required = false,
        children,
        class: className = '',
    }: {
        label?: string;
        /** id поля, к которому привязан label и сообщение об ошибке. */
        for?: string;
        hint?: string;
        error?: string;
        required?: boolean;
        children?: Snippet;
        class?: string;
    } = $props();

    const errorId = $derived(htmlFor ? `${htmlFor}-error` : undefined);
</script>

<div data-slot="form-field" class={cn('grid gap-2', className)}>
    {#if label}
        <Label for={htmlFor}>
            {label}
            {#if required}
                <span class="text-destructive" aria-hidden="true">*</span>
            {/if}
        </Label>
    {/if}

    {@render children?.()}

    {#if hint && !error}
        <p class="text-muted-foreground text-xs">{hint}</p>
    {/if}

    <InputError id={errorId} message={error} />
</div>
