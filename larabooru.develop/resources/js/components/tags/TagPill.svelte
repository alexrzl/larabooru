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
     * Цвет группы тега назначает админ (`TagCategoryColor`, HEX).
     *
     * V8: раньше он подставлялся как `color` текста поверх бейджа — светлый
     * оттенок делал подпись нечитаемой, а в тёмной теме тот же HEX проваливался.
     * Теперь цвет идёт через CSS-переменную `--tag-color` и красит **точку**
     * слева от названия: контраст текста задают токены темы, а цвет группы
     * остаётся видимым маркером.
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
    style={categoryColor ? `--tag-color: ${categoryColor}` : undefined}
>
    {#if removable}
        <!-- Крестик — часть овала (решение владельца 2026-12-01): подпись и ✕
             живут в одном чипе, без отдельной кнопки и зазора-пустышки.
             Зона нажатия крестика — 44×44 невидимым расширением (`before:-inset-3`):
             визуал 20px, но попасть по нему легко и на телефоне. -->
        <Badge variant={category} class="gap-1 py-1 pr-1">
            {#if categoryColor}
                <span
                    class="bg-(--tag-color) inline-block size-2 shrink-0 rounded-full"
                    aria-hidden="true"
                ></span>
            {/if}
            <span class="min-w-0 truncate">{label}</span>
            <button
                type="button"
                class="relative inline-flex size-5 shrink-0 items-center justify-center rounded-full text-current opacity-70 before:absolute before:-inset-3 before:content-[''] hover:opacity-100 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                aria-label={$t('tags.tags_remove', { name: label })}
                data-test="tag-pill-remove"
                onclick={() => onRemove?.(name)}
            >
                <XIcon class="size-3.5" />
            </button>
        </Badge>
    {:else}
        {#if href}
            <!-- Inertia-переход: ссылки тегов больше не перезагружают документ (F10). -->
            <Link {href} class="decoration-dotted hover:underline">
                {#if categoryColor}
                    <span
                        class="bg-(--tag-color) mr-0.5 inline-block size-2 shrink-0 rounded-full align-middle"
                        aria-hidden="true"
                    ></span>
                {/if}
                <Badge variant={category}>{label}</Badge>
            </Link>
        {:else}
            {#if categoryColor}
                <span
                    class="bg-(--tag-color) mr-0.5 inline-block size-2 shrink-0 rounded-full align-middle"
                    aria-hidden="true"
                ></span>
            {/if}
            <Badge variant={category}>{label}</Badge>
        {/if}

        {#if postCount !== undefined}
            <span class="text-muted-foreground text-[10px]">{postCount}</span>
        {/if}
    {/if}
</span>
