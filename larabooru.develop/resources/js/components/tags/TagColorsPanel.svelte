<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { t } from '@/stores/locale';

    /**
     * Цвета групп тегов (только админ): палитра + HEX/RGB.
     *
     * Цвет применяется к бейджам всех тегов категории (`TagPill`), а не к
     * отдельному тегу. HEX и RGB синхронизированы: можно вводить `#RRGGBB`
     * или `R,G,B`.
     */
    let {
        categories,
        colors,
    }: {
        categories: { value: string; label: string }[];
        colors: Record<string, string>;
    } = $props();

    // svelte-ignore state_referenced_locally
    let values = $state<Record<string, string>>({ ...colors });

    function toHex(input: string): string | null {
        const value = input.trim();
        const hex = value.match(/^#?([0-9a-f]{6})$/i);

        if (hex) {
            return `#${hex[1]}`.toUpperCase();
        }

        const rgb = value.match(/^(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})$/);

        if (!rgb) {
            return null;
        }

        const [r, g, b] = [Number(rgb[1]), Number(rgb[2]), Number(rgb[3])];

        if ([r, g, b].some((channel) => channel > 255)) {
            return null;
        }

        return `#${[r, g, b].map((channel) => channel.toString(16).padStart(2, '0')).join('')}`.toUpperCase();
    }

    function rgbOf(hex: string): string {
        const value = hex.replace('#', '');
        const [r, g, b] = [0, 2, 4].map(
            (offset) => parseInt(value.slice(offset, offset + 2), 16) || 0,
        );

        return `${r}, ${g}, ${b}`;
    }

    function applyText(category: string, input: string): void {
        const hex = toHex(input);

        if (hex !== null) {
            values[category] = hex;
        }
    }

    function save(): void {
        router.patch(
            '/tags/colors',
            { colors: values },
            { preserveScroll: true, preserveState: true },
        );
    }
</script>

<section class="grid gap-3" data-slot="tag-colors">
    <div
        class="text-muted-foreground hidden grid-cols-[minmax(120px,1fr)_56px_130px_140px] items-center gap-3 text-xs sm:grid"
    >
        <span>{$t('tags.colors_group')}</span>
        <span>{$t('tags.colors_palette')}</span>
        <span>HEX</span>
        <span>RGB</span>
    </div>

    {#each categories as category (category.value)}
        {@const hex = values[category.value] ?? '#888888'}
        <div
            class="flex flex-wrap items-center gap-2"
            data-slot="tag-color-row"
        >
            <span class="w-full truncate text-sm sm:w-40">
                {category.label}
            </span>

            <input
                type="color"
                class="border-input h-11 w-14 shrink-0 cursor-pointer rounded-md border bg-transparent p-0.5"
                value={hex}
                oninput={(event) =>
                    (values[category.value] = (
                        event.currentTarget as HTMLInputElement
                    ).value.toUpperCase())}
                aria-label={category.label}
            />

            <Input
                class="w-[110px] font-mono"
                value={hex}
                oninput={(event) =>
                    applyText(
                        category.value,
                        (event.currentTarget as HTMLInputElement).value,
                    )}
                placeholder="#RRGGBB"
            />

            <Input
                class="w-[130px] font-mono"
                value={rgbOf(hex)}
                oninput={(event) =>
                    applyText(
                        category.value,
                        (event.currentTarget as HTMLInputElement).value,
                    )}
                placeholder="R, G, B"
            />
        </div>
    {/each}

    <div class="pt-1">
        <Button size="sm" onclick={save}>{$t('common.save')}</Button>
    </div>
</section>
