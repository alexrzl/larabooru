<script lang="ts">
    import { onDestroy } from 'svelte';
    import Check from '@lucide/svelte/icons/check';
    import Copy from '@lucide/svelte/icons/copy';
    import X from '@lucide/svelte/icons/x';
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
        max = 200,
        debounce = 200,
        class: className = '',
        onclear,
        onremove,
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
        /** Кнопка «очистить теги»: показывается, когда есть хотя бы один тег. */
        onclear?: () => void;
        /**
         * Снятие чипа (крестик или Backspace) — новое значение списка.
         * В фильтрах по нему сразу применяют отбор (решение владельца 2026-12-01).
         */
        onremove?: (value: string) => void;
    } = $props();

    let query = $state('');
    let suggestions = $state<TagSuggestion[]>([]);
    let open = $state(false);
    let loading = $state(false);
    let activeIndex = $state(-1);
    let copied = $state(false);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let copiedTimer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | undefined;

    const selected = $derived(value.split(/\s+/).filter((tag) => tag !== ''));
    const hasRoom = $derived(selected.length < max);
    const suggestionListId = $derived(id ? `${id}-suggestions` : undefined);
    const limitHintId = $derived(id ? `${id}-limit` : undefined);

    /** id варианта в listbox — по нему `aria-activedescendant` озвучивает активную подсказку. */
    function optionId(suggestion: TagSuggestion): string {
        return `${suggestionListId ?? 'tags'}-opt-${suggestion.id}`;
    }

    const activeOptionId = $derived(
        activeIndex >= 0 && suggestions[activeIndex] !== undefined
            ? optionId(suggestions[activeIndex])
            : undefined,
    );

    /** Приведение одного тега к формату БД (ADR-0010): нижний регистр, пробелы → `_`. */
    function normalize(raw: string): string {
        return raw
            .trim()
            .toLowerCase()
            .replace(/\s+/g, '_')
            .replace(/^[+-]/, '');
    }

    /**
     * Разбор строки в список тегов. Как в booru: пробел (и запятая) — разделители,
     * подчёркивание остаётся частью имени. Ввод не «исправляем»: что прислали, то и теги.
     */
    function parseTokens(raw: string): string[] {
        return raw
            .split(/[\s,]+/)
            .map(normalize)
            .filter((tag) => tag !== '');
    }

    /** Добавляет теги пачкой. Возвращает то, что не влезло в лимит `max`. */
    function addTags(tokens: string[]): string[] {
        const next = [...selected];
        const leftover: string[] = [];

        for (const tag of tokens) {
            if (next.includes(tag)) {
                continue;
            }

            if (next.length >= max) {
                leftover.push(tag);

                continue;
            }

            next.push(tag);
        }

        if (next.length !== selected.length) {
            value = next.join(' ');
        }

        return leftover;
    }

    function commit(raw: string): void {
        const leftover = addTags(parseTokens(raw));

        query = leftover.join(' ');
        suggestions = [];
        open = false;
        activeIndex = -1;
    }

    /** Вставка списка: разбираем всё, что пришло из буфера обмена. */
    function handlePaste(event: ClipboardEvent): void {
        const text = event.clipboardData?.getData('text') ?? '';

        if (!/[\s,]/.test(text.trim())) {
            return; // одиночный тег — обычная вставка в поле
        }

        event.preventDefault();
        commit(text);
    }

    /** Ввод: как только появился разделитель, предыдущие токены становятся тегами. */
    function handleInput(event: Event): void {
        const raw = (event.currentTarget as HTMLInputElement).value;

        if (!/[\s,]/.test(raw)) {
            query = raw;
            schedule();

            return;
        }

        const parts = raw.split(/[\s,]+/);
        const tail = parts.pop() ?? '';
        const leftover = addTags(
            parts.map(normalize).filter((tag) => tag !== ''),
        );

        query = [...leftover, tail].join(' ');
        schedule();
    }

    function drop(tag: string): void {
        const next = selected.filter((item) => item !== tag).join(' ');

        value = next;
        onremove?.(next);
    }

    /** Копирует список в формате БД: через пробел, с подчёркиваниями. */
    async function copyList(): Promise<void> {
        const text = selected.join(' ');

        try {
            await navigator.clipboard.writeText(text);
        } catch {
            const area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }

        copied = true;

        if (copiedTimer !== undefined) {
            clearTimeout(copiedTimer);
        }

        copiedTimer = setTimeout(() => (copied = false), 1500);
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
                    (item: {
                        id: string;
                        attributes: Omit<TagSuggestion, 'id'>;
                    }) =>
                        ({
                            id: Number(item.id),
                            ...item.attributes,
                        }) as TagSuggestion,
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
            activeIndex =
                activeIndex <= 0 ? suggestions.length - 1 : activeIndex - 1;

            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            commit(
                activeIndex >= 0
                    ? (suggestions[activeIndex]?.name ?? query)
                    : query,
            );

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

        if (copiedTimer !== undefined) {
            clearTimeout(copiedTimer);
        }

        controller?.abort();
    });
</script>

<div class={cn('grid gap-2', className)} data-slot="tag-input">
    <!-- Единый стандарт блока фильтров (решение владельца 2026-12-01): все
         контролы одной высоты — 44px, как `Input`/`Select`/`Button` (SPEC §2.6).
         Чтобы поле не выглядело пустым, сам чип вырос до 30px (крестик внутри
         овала, см. `TagPill`). -->
    <div
        class="border-input focus-within:border-ring focus-within:ring-ring flex min-h-11 flex-wrap items-center gap-1 rounded-md border px-2 py-1 focus-within:ring-[3px]"
    >
        {#each selected as tag (tag)}
            <TagPill name={tag} removable onRemove={drop} />
        {/each}

        <input
            {id}
            value={query}
            oninput={handleInput}
            onpaste={handlePaste}
            onkeydown={onKeydown}
            onfocus={() => {
                if (suggestions.length > 0) open = true;
            }}
            onblur={() => {
                // Клик по подсказке не отнимает фокус (mousedown отменяется),
                // поэтому список закрывается без таймера.
                open = false;
                activeIndex = -1;
            }}
            {placeholder}
            autocomplete="off"
            role="combobox"
            aria-expanded={open}
            aria-controls={suggestionListId}
            aria-autocomplete="list"
            aria-activedescendant={activeOptionId}
            aria-describedby={!hasRoom ? limitHintId : undefined}
            class="min-w-24 flex-1 bg-transparent text-sm outline-none"
        />

        {#if selected.length > 0 && onclear}
            <button
                type="button"
                class="text-destructive hover:text-destructive/80 focus-visible:ring-ring rounded-md p-2 focus-visible:ring-2 focus-visible:outline-none"
                aria-label={$t('tags.clear_tags')}
                title={$t('tags.clear_tags')}
                data-test="tags-clear"
                onclick={onclear}
            >
                <X class="size-3.5" />
            </button>
        {/if}

        {#if selected.length > 0}
            <button
                type="button"
                class="text-muted-foreground hover:text-foreground focus-visible:ring-ring rounded-md p-2 focus-visible:ring-2 focus-visible:outline-none"
                aria-label={$t('tags.tags_copy')}
                title={copied ? $t('tags.tags_copied') : $t('tags.tags_copy')}
                data-test="tags-copy"
                onclick={copyList}
            >
                {#if copied}
                    <Check
                        class="size-3.5 text-emerald-600 dark:text-emerald-400"
                    />
                {:else}
                    <Copy class="size-3.5" />
                {/if}
            </button>
        {/if}

        {#if loading}
            <Spinner class="text-muted-foreground size-3.5" />
        {/if}
    </div>

    {#if name}
        <input type="hidden" {name} value={selected.join(' ')} />
    {/if}

    {#if !hasRoom}
        <!-- Лимит не блокирует поле: теги можно удалять и продолжать печатать. -->
        <p id={limitHintId} class="text-muted-foreground text-xs" role="status">
            {$t('tags.tags_limit_reached', { max })}
        </p>
    {/if}

    {#if open}
        <ul
            id={suggestionListId}
            role="listbox"
            aria-label={$t('tags.tags_suggestions')}
            class="bg-popover z-50 max-h-64 overflow-y-auto rounded-md border shadow-md"
            onmousedown={(event) => {
                // Не даём полю потерять фокус до события click — иначе список
                // закрывается в onblur и выбор не срабатывает.
                event.preventDefault();
            }}
        >
            {#each suggestions as suggestion, index (suggestion.id)}
                <!-- role="option" без вложенных интерактивов (ARIA APG, V7):
                     раньше внутри лежала `<button>`, клик и фокус конфликтовали.
                     Клавиатура (стрелки/Enter) обрабатывается на самом combobox,
                     поэтому отдельный keydown у option не нужен. -->
                <!-- svelte-ignore a11y_click_events_have_key_events -->
                <li
                    id={optionId(suggestion)}
                    role="option"
                    aria-selected={index === activeIndex}
                    tabindex="-1"
                    class={cn(
                        'hover:bg-accent flex cursor-pointer items-center justify-between gap-2 px-2 py-1.5 text-left text-sm',
                        index === activeIndex && 'bg-accent',
                    )}
                    onclick={() => commit(suggestion.name)}
                    onmouseenter={() => (activeIndex = index)}
                >
                    <TagPill
                        name={suggestion.name}
                        category={suggestion.category}
                    />
                    <span class="text-muted-foreground text-xs">
                        {suggestion.post_count}
                    </span>
                </li>
            {/each}
        </ul>
    {/if}
</div>
