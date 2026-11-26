<script lang="ts">
    import { page } from '@inertiajs/svelte';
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

    /** Цвет группы тега (категории) — назначает админ, хранится в 	agColors. */
    const categoryColor = $derived((page.props.tagColors as Record<string, string> | undefined)?.[category] ?? null);
</script>

<span class={cn('inline-flex items-center gap-1', className)} data-slot="tag-pill">
    {#if categoryColor}
        <span
            class="size-2 shrink-0 rounded-full"
            style="background-color: {categoryColor}"
            aria-hidden="true"
        ></span>
    {/if}
    {#if href}
        <a {href} class="decoration-dotted hover:underline">
            <Badge variant={category}>{label}</Badge>
        </a>
    {:else}
        <Badge variant={category}>{label}</Badge>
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
