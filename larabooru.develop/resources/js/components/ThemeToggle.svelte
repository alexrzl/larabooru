<script lang="ts">
    import Moon from '@lucide/svelte/icons/moon';
    import Sun from '@lucide/svelte/icons/sun';
    import { themeState } from '@/lib/theme.svelte';
    import { t } from '@/stores/locale';

    /**
     * Компактный переключатель темы в шапке (День / Ночь).
     *
     * Клик по иконке сразу применяет схему; полный выбор (включая «как в
     * системе» и все схемы) — в меню аккаунта и в `/settings/appearance`.
     */
    const { appearance, updateAppearance } = themeState();
</script>

<div
    class="border-input bg-muted/40 flex items-center rounded-md border p-0.5"
    data-slot="theme-toggle"
>
    <button
        type="button"
        class="inline-flex items-center justify-center rounded p-3.5 transition-colors motion-reduce:transition-none {appearance.value ===
        'light'
            ? 'bg-background text-foreground shadow-sm'
            : 'text-muted-foreground hover:text-foreground'}"
        aria-pressed={appearance.value === 'light'}
        title={$t('common.appearance_light')}
        data-test="theme-light"
        onclick={() => updateAppearance('light')}
    >
        <Sun class="size-4" />
    </button>
    <button
        type="button"
        class="inline-flex items-center justify-center rounded p-3.5 transition-colors motion-reduce:transition-none {appearance.value ===
        'dark'
            ? 'bg-background text-foreground shadow-sm'
            : 'text-muted-foreground hover:text-foreground'}"
        aria-pressed={appearance.value === 'dark'}
        title={$t('common.appearance_dark')}
        data-test="theme-dark"
        onclick={() => updateAppearance('dark')}
    >
        <Moon class="size-4" />
    </button>
</div>
