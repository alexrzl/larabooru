<script lang="ts">
    import { cn } from '@/lib/utils';

    let {
        value = $bindable(''),
        class: className = '',
        ...rest
    }: {
        value?: string;
        class?: string;
        [key: string]: unknown;
    } = $props();
</script>

<textarea
    bind:value
    data-slot="textarea"
    class={cn(
        'border-input placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-ring aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive dark:bg-input/30 flex field-sizing-content min-h-16 w-full rounded-md border bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] motion-reduce:transition-none outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
        className,
    )}
    {...rest}
></textarea>
