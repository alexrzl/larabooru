<script lang="ts">
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import LoaderCircle from '@lucide/svelte/icons/loader-circle';

    /**
     * Индикатор загрузки (V10): `role="status"` + подпись для скринридера,
     * и `motion-reduce` — при `prefers-reduced-motion` вращение отключается.
     */
    let {
        class: className = '',
        label,
        ...rest
    }: {
        class?: string;
        /** Подпись для скринридера; по умолчанию «Загрузка…». */
        label?: string;
        [key: string]: unknown;
    } = $props();
</script>

<LoaderCircle
    class={cn('animate-spin motion-reduce:animate-none', className)}
    role="status"
    aria-label={label ?? $t('common.loading')}
    {...rest}
/>
