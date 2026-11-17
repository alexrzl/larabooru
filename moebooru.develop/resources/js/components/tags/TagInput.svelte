<script lang="ts">
    import { onDestroy } from 'svelte';
    import TagPill from './TagPill.svelte';
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import { Spinner } from '@/components/ui/spinner';
    import tagsRoute from '@/routes/api/tags';
    import type { TagSuggestion } from '@/types/tag';

    let {
        value = $bindable(''),
        id,
        name,
        placeholder = '',
        limit = 10,
        max = 20,
        debounce = 200,
        class: className = '',
    }: {
        /** `tags_string` — теги через пробел (ADR-0010), как в `StorePostRequest`. */
        value?: string;
        id?: string;
        name?: string;
        placeholder?: string;
        limit?: number;
        max?: number;
        /** Задержка автодополнения, мс (TZ_DEVELOPER.md 4.1 — 200). */
        debounce?: number;
        class?: string;
    } = $props();

    let query = $state('');
    let suggestions = $state<TagSuggestion[]>([]);
    let open = $state(false);
    let loading = $state(false);
    let activeIndex = $state(-1);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | undefined;

    const selected = $derived(value.split(/\s+/).filter((tag) => tag !== ''));
    const hasRoom = $derived(selected.length < max);
    const suggestionListId = $derived(id ? `${id}-suggestions` : undefined);

    /** Приведение ввода к формату БД (ADR-0010): нижний регистр, пробелы → `_`. */
    function normalize(raw: string): string {
        return raw
            .trim()
            .toLowerCase()
            .replace(/\s+/g, '_')
            .replace(/^[+-]/, '');
    }

    function commit(raw: string): void {
        const tag = normalize(raw);

        if (tag === '' || !hasRoom || selected.includes(tag)) {
            query = '';
            open = false;
            return;
        }

        value = [...selected, tag].join(' ');
        query = '';
        suggestions = [];
        open = false;
        activeIndex = -1;
    }

    function drop(tag: string): void {
        value = selected.filter((item) => item !== tag).join(' ');
    }

    function schedule(): void {
        if (timer !== undefined) {
            clearTimeout(timer);
        }

        timer = setTimeout(() => void load(), debounce);
    }

    async function load(): Promise<void> {
        const term = query.trim();

        if (term === '') {
            suggestions = [];
            open = false;
            return;
        }

        controller?.abort();
        controller = new AbortController();
        loading = true;

        try {
            const response = await fetch(
                tagsRoute.autocomplete.url({ query: { q: term, limit } }),
                {
                    headers: { Accept: 'application/vnd.api+json' },
                    signal: controller.signal,
                },
            );

            if (!response.ok) {
                suggestions = [];
                open = false;
                return;
            }

            const payload = await response.json();

            suggestions = (payload.data ?? [])
                .map(
                    (item: { id: string; attributes: Omit<TagSuggestion, 'id'> }) =>
                        ({ id: Number(item.id), ...item.attributes }) as TagSuggestion,
                )
                .filter((item: TagSuggestion) => !selected.includes(item.name));

            open = suggestions.length > 0;
            activeIndex = -1;
        } catch {
            // Отмена запроса или сеть недоступна — подсказки просто не показываем.
        } finally {
            loading = false;
        }
    }

    function onKeydown(event: KeyboardEvent): void {
        if (event.key === 'ArrowDown' && suggestions.length > 0) {
            event.preventDefault();
            activeIndex = (activeIndex + 1) % suggestions.length;
            open = true;

            return;
        }

        if (event.key === 'ArrowUp' && suggestions.length > 0) {
            event.preventDefault();
            activeIndex = activeIndex <= 0 ? suggestions.length - 1 : activeIndex - 1;

            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            commit(activeIndex >= 0 ? (suggestions[activeIndex]?.name ?? query) : query);

            return;
        }

        if (event.key === 'Escape') {
            open = false;
            activeIndex = -1;

            return;
        }

        if (event.key === 'Backspace' && query === '' && selected.length > 0) {
            event.preventDefault();

            const last = selected[selected.length - 1];

            if (last !== undefined) {
                drop(last);
            }
        }
    }

    onDestroy(() => {
        if (timer !== undefined) {
            clearTimeout(timer);
        }

        controller?.abort();
    });
</script>

<div class={cn('grid gap-2', className)} data-slot="tag-input">
    <div
        class="border-input focus-within:border-ring focus-within:ring-ring/50 flex min-h-9 flex-wrap items-center gap-1 rounded-md border px-2 py-1 focus-within:ring-[3px]"
    >
        {#each selected as tag (tag)}
            <TagPill name={tag} removable onRemove={drop} />
        {/each}

        <input
            {id}
            bind:value={query}
            oninput={schedule}
            onkeydown={onKeydown}
            onfocus={() => {
                if (suggestions.length > 0) open = true;
            }}
            onblur={() => {
                // Клик по подсказке успевает сработать до закрытия списка.
                setTimeout(() => (open = false), 150);
            }}
            {placeholder}
            autocomplete="off"
            role="combobox"
            aria-expanded={open}
            aria-controls={suggestionListId}
            aria-autocomplete="list"
            disabled={!hasRoom}
            class="min-w-24 flex-1 bg-transparent text-sm outline-none disabled:cursor-not-allowed"
        />

        {#if loading}
            <Spinner class="text-muted-foreground size-3.5" />
        {/if}
    </div>

    {#if name}
        <input type="hidden" {name} value={selected.join(' ')} />
    {/if}

    {#if open}
        <ul
            id={suggestionListId}
            role="listbox"
            aria-label={$t('common.tags_suggestions')}
            class="bg-popover z-50 max-h-64 overflow-y-auto rounded-md border shadow-md"
        >
            {#each suggestions as suggestion, index (suggestion.id)}
                <li role="option" aria-selected={index === activeIndex}>
                    <button
                        type="button"
                        class={cn(
                            'hover:bg-accent flex w-full items-center justify-between gap-2 px-2 py-1.5 text-left text-sm',
                            index === activeIndex && 'bg-accent',
                        )}
                        onmousedown={(event) => {
                            event.preventDefault();
                            commit(suggestion.name);
                        }}
                    >
                        <TagPill name={suggestion.name} category={suggestion.category} />
                        <span class="text-muted-foreground text-xs">
                            {suggestion.post_count}
                        </span>
                    </button>
                </li>
            {/each}
        </ul>
    {/if}
</div>
