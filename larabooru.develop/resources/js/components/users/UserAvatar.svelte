<script lang="ts">
    import { cn } from '@/lib/utils';
    import {
        Avatar,
        AvatarFallback,
        AvatarImage,
    } from '@/components/ui/avatar';

    let {
        name,
        src,
        size = 'default',
        class: className = '',
    }: {
        name: string;
        src?: string | null;
        size?: 'sm' | 'default' | 'lg';
        class?: string;
    } = $props();

    const sizeClasses: Record<'sm' | 'default' | 'lg', string> = {
        sm: 'size-6 text-[10px]',
        default: 'size-8 text-xs',
        lg: 'size-12 text-sm',
    };

    /** Инициалы из первых двух слов имени. */
    const initials = $derived(
        name
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((word) => word.charAt(0).toUpperCase())
            .join(''),
    );
</script>

<Avatar class={cn(sizeClasses[size], className)}>
    {#if src}
        <AvatarImage {src} alt={name} />
    {/if}
    <AvatarFallback>{initials}</AvatarFallback>
</Avatar>
