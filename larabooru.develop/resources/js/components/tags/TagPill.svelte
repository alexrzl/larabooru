<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import { Badge } from '@/components/ui/badge';
    import XIcon from '@lucide/svelte/icons/x';
    import type { TagCategory } from '@/types/tag';

    let {
        name,
        category = 'general',
        postCount,
        href,
        removable = false,
        onRemove,
        class: className = '',
    }: {
        name: string;
        category?: TagCategory;
        postCount?: number;
        href?: string;
        /** Показать крестик (TagInput, фильтры). */
        removable?: boolean;
        onRemove?: (name: string) => void;
        class?: string;
    } = $props();

    /** В БД теги с подчёркиваниями (ADR-0010), в интерфейсе — с пробелами. */
    const label = $derived(name.replace(/_/g, ' '));

    /**
     * Цвет группы тега (категории) — назначает админ. Берём его для **текста**
     * тега (согласовано 2026-11-27), точка-индикатор больше не рисуется.
     */
    const categoryColor = $derived(
        (page.props.tagColors as Record<string, string> | undefined)?.[
            category
        ] ?? null,
    );
</script>

<span
    class={cn('inline-flex items-center gap-1', className)}
    data-slot="tag-pill"
>
    {#if href}
        <!-- Inertia-переход: ссылки тегов больше не перезагружают документ (F10). -->
        <Link {href} class="decoration-dotted hover:underline">
            <Badge
                variant={category}
                style={categoryColor ? `color: ${categoryColor}` : undefined}
            >
                {label}
            </Badge>
        </Link>
    {:else}
        <Badge
            variant={category}
            style={categoryColor ? `color: ${categoryColor}` : undefined}
        >
            {label}
        </Badge>
    {/if}

    {#if postCount !== undefined}
        <span class="text-muted-foreground text-[10px]">{postCount}</span>
    {/if}

    {#if removable}
        <button
            type="button"
            class="text-muted-foreground hover:text-foreground focus-visible:ring-ring rounded-full p-0.5 focus-visible:ring-2 focus-visible:outline-none"
            aria-label={$t('tags.tags_remove', { name: label })}
            onclick={() => onRemove?.(name)}
        >
            <XIcon class="size-3" />
        </button>
    {/if}
</span>
