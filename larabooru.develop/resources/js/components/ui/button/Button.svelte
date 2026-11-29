<script lang="ts">
    import type { Snippet } from 'svelte';
    import { Spinner } from '@/components/ui/spinner';
    import { cn } from '@/lib/utils';

    type Variant =
        | 'default'
        | 'secondary'
        | 'ghost'
        | 'destructive'
        | 'outline'
        | 'link';
    type Size = 'default' | 'sm' | 'lg' | 'icon';
    /**
     * F7: строгий тип здесь невозможен — `asChild` рендерит не только
     * `<button>`, но и `<Link>` (Inertia): его `onclick` принимает другой
     * набор аргументов, и любой узкий тип ломает все ссылки-кнопки.
     * Опечатки в `variant`/`size` ловит сам `Variant`/`Size`.
     */
    type AsChildProps = {
        class?: string;
        onClick?: (event: MouseEvent) => void;
        [key: string]: any;
    };

    const base =
        'inline-flex items-center justify-center gap-2 rounded-md text-sm font-medium transition-colors motion-reduce:transition-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:pointer-events-none disabled:opacity-50';

    const variants: Record<Variant, string> = {
        default: 'bg-primary text-primary-foreground shadow hover:bg-primary/90',
        secondary:
            'bg-secondary text-secondary-foreground shadow-sm hover:bg-secondary/80',
        ghost: 'hover:bg-accent hover:text-accent-foreground',
        destructive:
            'bg-destructive text-destructive-foreground shadow hover:bg-destructive/90 dark:bg-destructive/60',
        outline: 'border border-input bg-background hover:bg-accent hover:text-accent-foreground',
        link: 'text-primary underline-offset-4 hover:underline',
    };

    const sizes: Record<Size, string> = {
        default: 'h-11 min-h-11 px-4 py-2',
        sm: 'h-8 rounded-md px-3 text-xs',
        lg: 'h-11 min-h-11 rounded-md px-8',
        icon: 'h-11 w-11',
    };

    let {
        children,
        asChild = false,
        variant = 'default',
        size = 'default',
        class: className = '',
        type = 'button',
        loading = false,
        disabled = false,
        ...rest
    }: {
        children?: Snippet<[AsChildProps]>;
        asChild?: boolean;
        variant?: Variant;
        size?: Size;
        class?: string;
        type?: 'button' | 'submit' | 'reset';
        /** Показывает спиннер и блокирует кнопку (формы загрузки/отправки). */
        loading?: boolean;
        disabled?: boolean;
        [key: string]: unknown;
    } = $props();

    const classes = () => cn(base, variants[variant], sizes[size], className);
</script>

{#if asChild}
    {@render children?.({ class: classes(), ...rest })}
{:else}
    <button
        class={classes()}
        type={type}
        disabled={disabled || loading}
        aria-busy={loading}
        {...rest}
    >
        {#if loading}
            <Spinner class="size-4" strokeWidth={3} />
        {/if}
        {@render children?.({})}
    </button>
{/if}
