<script lang="ts">
    import { cn } from '@/lib/utils';
    import { t } from '@/stores/locale';
    import { themeState } from '@/lib/theme.svelte';
    import { COLOR_SCHEMES, type ColorScheme } from '@/types';

    const { scheme, resolvedAppearance, updateColorScheme } = themeState();

    /** Имена схем — имена собственные (не переводятся); «По умолчанию» — через `$t`. */
    const labels: Record<ColorScheme, string> = {
        default: '',
        nord: 'Nord',
        dracula: 'Dracula',
        solarized: 'Solarized',
        gruvbox: 'Gruvbox',
        catppuccin: 'Catppuccin',
        'tokyo-night': 'Tokyo Night',
        'rose-pine': 'Rosé Pine',
    };
</script>

<div
    class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4"
    role="group"
    aria-label={$t('common.color_scheme_aria')}
>
    {#each COLOR_SCHEMES as value (value)}
        <button
            type="button"
            onclick={() => updateColorScheme(value)}
            aria-pressed={scheme.value === value}
            class={cn(
                'flex items-center gap-2 rounded-lg border p-2 text-left transition-colors motion-reduce:transition-none',
                scheme.value === value
                    ? 'border-primary bg-accent/60'
                    : 'hover:bg-accent/40',
            )}
        >
            <!-- Свотч рендерится токенами самой схемы: `data-theme` на превью
                 (и `dark`, если сейчас ночной режим) — см. ADR-0022. -->
            <span
                data-theme={value}
                class:dark={resolvedAppearance() === 'dark'}
                class="bg-background border-border flex size-8 shrink-0 items-center justify-center rounded-md border"
            >
                <span class="bg-primary size-4 rounded-full"></span>
            </span>

            <span class="text-xs">
                {value === 'default'
                    ? $t('common.color_scheme_default')
                    : labels[value]}
            </span>
        </button>
    {/each}
</div>
