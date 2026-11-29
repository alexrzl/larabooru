<script lang="ts">
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import { Button } from '@/components/ui/button';
    import ChevronLeftIcon from '@lucide/svelte/icons/chevron-left';
    import ChevronRightIcon from '@lucide/svelte/icons/chevron-right';
    import type { CursorPaginationMeta } from '@/types/pagination';

    let {
        meta,
        onPrev,
        onNext,
        disabled = false,
        class: className = '',
    }: {
        /** `meta` из ответа API v1 или Inertia-props (ADR-0009). */
        meta: CursorPaginationMeta;
        onPrev: (cursor: string) => void;
        onNext: (cursor: string) => void;
        disabled?: boolean;
        class?: string;
    } = $props();

    const canGoPrev = $derived(meta.prev_cursor !== null);
    const canGoNext = $derived(meta.has_more && meta.next_cursor !== null);
</script>

<nav
    data-slot="pagination"
    aria-label={$t('common.pagination_label')}
    class={cn('flex items-center justify-center gap-2', className)}
>
    <Button
        variant="outline"
        size="default"
        disabled={disabled || !canGoPrev}
        onclick={() => meta.prev_cursor !== null && onPrev(meta.prev_cursor)}
    >
        <ChevronLeftIcon class="size-4" />
        {$t('common.pagination_prev')}
    </Button>

    <Button
        variant="outline"
        size="default"
        disabled={disabled || !canGoNext}
        onclick={() => meta.next_cursor !== null && onNext(meta.next_cursor)}
    >
        {$t('common.pagination_next')}
        <ChevronRightIcon class="size-4" />
    </Button>
</nav>
