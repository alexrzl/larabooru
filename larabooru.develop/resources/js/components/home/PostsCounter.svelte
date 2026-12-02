<script lang="ts">
    import { t } from '@/stores/locale';
    import { cn } from '@/lib/utils';

    /**
     * Счётчик изображений в постах (главная в режиме `counter`).
     *
     * Цифры — пиксельные PNG-персонажи из `public/images/counter/{0..9}.png`
     * (68×150, прозрачный фон). Число выводится без ведущих нулей: счётчик
     * читается как «25», а не «000025».
     *
     * Для скринридера счётчик — один `role="img"` с подписью; сами картинки
     * декоративные (`alt=""`, `aria-hidden`), чтобы число не читалось по цифрам.
     */
    let {
        value,
        class: className = '',
    }: {
        value: number;
        class?: string;
    } = $props();

    /** Значение приходит с сервера целым; мусор (NaN/∞) рисуем как 0. */
    const display = $derived(
        Number.isFinite(value) ? Math.max(0, Math.trunc(value)) : 0,
    );
    const digits = $derived(String(display).split(''));
</script>

<div
    class={cn('flex items-end justify-center', className)}
    role="img"
    aria-label={`${$t('home.counter_label')}: ${display}`}
    data-slot="posts-counter"
>
    {#each digits as digit, index (index)}
        <img
            src={`/images/counter/${digit}.png`}
            alt=""
            aria-hidden="true"
            width="68"
            height="150"
            draggable="false"
            class="h-20 w-auto select-none [image-rendering:pixelated] sm:h-32"
        />
    {/each}
</div>
