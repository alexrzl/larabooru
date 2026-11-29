<script lang="ts">
    import { cn } from '@/lib/utils';

    /**
     * Пилюля непрочитанного (V14): одно место для бейджа аккаунта, пункта
     * «Личные сообщения» и колокольчика.
     *
     * - больше 99 — «99+», чтобы число не вылезало за круглую кнопку;
     * - пилюля `aria-hidden`: счётчик озвучивается через `aria-label`
     *   кнопки-владельца (см. `AppSidebarHeader`, `NotificationBell`).
     *
     * Позиционирование задаёт вызывающий: в шапке бейдж абсолютный, в меню —
     * обычный элемент строки (`ml-auto`).
     */
    let {
        count,
        class: className = '',
        testId,
    }: {
        count: number;
        class?: string;
        /** `data-test` для e2e; без него атрибут не рендерится. */
        testId?: string;
    } = $props();

    const display = $derived(count > 99 ? '99+' : String(count));
</script>

{#if count > 0}
    <span
        class={cn(
            'bg-primary text-primary-foreground flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-semibold',
            className,
        )}
        aria-hidden="true"
        data-test={testId}
    >
        {display}
    </span>
{/if}
