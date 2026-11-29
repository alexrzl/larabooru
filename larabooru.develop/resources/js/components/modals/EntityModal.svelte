<script lang="ts">
    import { Dialog as DialogPrimitive } from 'bits-ui';
    import { DialogDescription, DialogTitle } from '@/components/ui/dialog';
    import { Button } from '@/components/ui/button';
    import { t } from '@/stores/locale';
    import type { Snippet } from 'svelte';
    import ConfirmDialog from '@/components/modals/ConfirmDialog.svelte';

    /**
     * Общая обёртка модальных форм (макет согласован 2026-11-26).
     *
     * Геометрия и поведение — по `docs/design/modals/SPEC.md` §2/§3/§5:
     * затемнение `rgba(9,9,11,.46)` с blur 1.5px, радиус окна 14px,
     * `max-height: calc(100vh - 48px)`, тело 18/20 с шагом 14px, зона ✕ 44px,
     * автофокус первого поля, `<fieldset disabled>` на время отправки
     * и фокус на первое поле с ошибкой 422.
     *
     * Форма остаётся в `children` (у каждой свой `useForm`), а кнопка отправки
     * в футере ссылается на неё через `form={formId}` — так кнопка всегда
     * видна, даже если тело прокручивается.
     *
     * `open` контролируется снаружи (окно живёт, пока страница показывает
     * `?modal=…`): ESC и клик по подложке не закрывают его напрямую, а проходят
     * через `requestClose()` — иначе bits-ui закрывал окно в обход dirty-guard.
     */
    type Size = 'sm' | 'md' | 'lg' | 'xl';

    let {
        open = true,
        onclose,
        title,
        subtitle,
        size = 'md',
        processing = false,
        dirty = false,
        submitLabel,
        formId,
        errors = {},
        progress = null,
        danger,
        children,
    }: {
        open?: boolean;
        onclose: () => void;
        title: string;
        subtitle?: string;
        size?: Size;
        processing?: boolean;
        dirty?: boolean;
        submitLabel?: string;
        formId: string;
        /** Ошибки 422 формы — по ним ставим фокус на первое проблемное поле. */
        errors?: Record<string, string>;
        /** Прогресс отправки 0..100 (загрузка файла, F15). */
        progress?: number | null;
        danger?: Snippet;
        children?: Snippet;
    } = $props();

    let confirmClose = $state(false);
    /** Тело окна: в нём ищем первое поле для автофокуса и первое поле с ошибкой. */
    let bodyEl = $state<HTMLFieldSetElement | null>(null);

    // bits-ui хранит собственное состояние `open` и при ESC/клике по подложке
    // закрывает окно до нашего обработчика. Держим его синхронно: если закрытие
    // отменено (есть изменения или идёт отправка) — возвращаем окно.
    // Окно всегда открыто при монтировании: `open` — стартовое значение.
    // svelte-ignore state_referenced_locally
    let dialogOpen = $state(open);

    const widths: Record<Size, string> = {
        sm: 'sm:max-w-[480px]',
        md: 'sm:max-w-[560px]',
        lg: 'sm:max-w-[720px]',
        xl: 'sm:max-w-[900px]',
    };

    /**
     * Первое поле формы — для автофокуса и для фокуса после ошибки 422.
     * `button` нужен, потому что триггеры `Select` и табы — это кнопки,
     * а зона загрузки в `UploadZone` — `div[role="button"]`.
     */
    const FIELD_SELECTOR = [
        'input:not([type="hidden"]):not([disabled])',
        'textarea:not([disabled])',
        'select:not([disabled])',
        'button:not([disabled]):not([tabindex="-1"])',
        '[role="button"][tabindex]:not([tabindex="-1"])',
        '[role="combobox"]:not([disabled])',
    ].join(', ');

    /** Видимые и доступные элементы — скрытый `<input type="file">` не в счёт. */
    function focusableFields(root: HTMLElement | null): HTMLElement[] {
        if (root === null) {
            return [];
        }

        return Array.from(
            root.querySelectorAll<HTMLElement>(FIELD_SELECTOR),
        ).filter(
            (element) =>
                element.offsetParent !== null &&
                !element.hasAttribute('disabled') &&
                element.getAttribute('aria-hidden') !== 'true',
        );
    }

    /**
     * Фокус на поле с ошибкой 422. У `TagInput` имя живёт на hidden-поле,
     * а сам ввод — на `id="…-tags"`, поэтому ищем по имени, затем по id
     * и его суффиксу; если ничего не нашли — фокусируем первое поле формы.
     */
    function focusField(name: string): void {
        if (bodyEl === null) {
            return;
        }

        const escaped =
            typeof CSS !== 'undefined' && CSS.escape ? CSS.escape(name) : name;

        const candidates = [
            `[name="${escaped}"]`,
            `#${escaped}`,
            `[id$="-${escaped}"]`,
        ];

        for (const selector of candidates) {
            const field = bodyEl.querySelector<HTMLElement>(selector);

            if (
                field !== null &&
                field.offsetParent !== null &&
                !field.hasAttribute('disabled')
            ) {
                field.focus();

                return;
            }
        }

        focusableFields(bodyEl)[0]?.focus();
    }

    function requestClose(): void {
        if (processing) {
            dialogOpen = true;

            return;
        }

        if (dirty) {
            confirmClose = true;
            dialogOpen = true;

            return;
        }

        dialogOpen = false;
        onclose();
    }

    function confirmDiscard(): void {
        confirmClose = false;
        dialogOpen = false;
        onclose();
    }

    // Ошибки 422: по спеке фокус уходит на первое поле с ошибкой, чтобы
    // пользователь не искал причину прокруткой. Срабатывает на новую порцию
    // ошибок (Inertia отдаёт новый объект `errors`).
    let handledErrors = $state<Record<string, string>>({});

    $effect(() => {
        const current = errors;

        if (
            current === handledErrors ||
            Object.keys(current ?? {}).length === 0
        ) {
            return;
        }

        handledErrors = current;

        const [first] = Object.keys(current);

        if (first !== undefined) {
            focusField(first);
        }
    });
</script>

<DialogPrimitive.Root
    bind:open={dialogOpen}
    onOpenChange={(value) => !value && requestClose()}
>
    <DialogPrimitive.Portal>
        <!-- SPEC §2: затемнение rgba(9,9,11,.46) + blur 1.5px. -->
        <DialogPrimitive.Overlay
            class="fixed inset-0 z-50 bg-[rgba(9,9,11,0.46)] backdrop-blur-[1.5px]"
        />

        <DialogPrimitive.Content
            class={[
                'bg-background fixed top-1/2 left-1/2 z-50 flex max-h-[calc(100vh-48px)] w-full -translate-x-1/2 -translate-y-1/2',
                'flex-col gap-0 overflow-hidden rounded-[14px] border p-0 shadow-[0_24px_64px_-12px_rgba(0,0,0,0.35)]',
                'max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:max-w-none max-sm:translate-x-0',
                'max-sm:translate-y-0 max-sm:rounded-t-2xl max-sm:rounded-b-none',
                widths[size],
            ].join(' ')}
            onOpenAutoFocus={(event) => {
                // По умолчанию bits-ui фокусирует ✕ — по спеке первым должен
                // получить фокус первый поле формы.
                const [field] = focusableFields(bodyEl);

                if (field !== undefined) {
                    event.preventDefault();
                    field.focus();
                }
            }}
        >
            <header
                class="flex items-start justify-between gap-4 border-b px-5 pt-4 pb-3"
            >
                <div class="grid gap-1">
                    <DialogTitle class="text-base">{title}</DialogTitle>
                    {#if subtitle}
                        <DialogDescription class="text-[12.5px]">
                            {subtitle}
                        </DialogDescription>
                    {/if}
                </div>

                <!-- Зона нажатия ✕ — 44px (SPEC §2), крестик внутри 28px. -->
                <button
                    type="button"
                    class="text-muted-foreground hover:bg-accent -mt-2 -mr-2 inline-flex size-11 shrink-0 items-center justify-center rounded-md disabled:opacity-50"
                    aria-label={$t('common.close')}
                    disabled={processing}
                    onclick={requestClose}
                >
                    <span class="text-lg leading-none" aria-hidden="true">
                        ✕
                    </span>
                </button>
            </header>

            <fieldset
                bind:this={bodyEl}
                class="min-h-0 flex-1 overflow-y-auto px-5 py-[18px]"
                disabled={processing}
                data-slot="modal-body"
            >
                <div class="grid gap-[14px]">
                    {@render children?.()}
                </div>
            </fieldset>

            <footer class="bg-muted/40 flex flex-col gap-2 border-t px-5 py-3">
                {#if progress !== null}
                    <!-- F15: загрузка до 500 МБ должна показывать прогресс. -->
                    <div class="flex items-center gap-2">
                        <div
                            class="bg-muted h-1.5 w-full overflow-hidden rounded-full"
                            role="progressbar"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow={Math.round(progress)}
                            aria-label={$t('posts.upload_progress', {
                                percent: Math.round(progress),
                            })}
                        >
                            <div
                                class="bg-primary h-full transition-[width] duration-150 motion-reduce:transition-none"
                                style={`width: ${Math.round(progress)}%`}
                            ></div>
                        </div>
                        <span
                            class="text-muted-foreground text-xs tabular-nums"
                            aria-hidden="true"
                        >
                            {Math.round(progress)}%
                        </span>
                    </div>
                {/if}

                <div class="flex items-center justify-end gap-2">
                    {#if danger}
                        <div class="mr-auto">{@render danger()}</div>
                    {/if}

                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onclick={requestClose}
                    >
                        {$t('common.cancel')}
                    </Button>

                    <Button
                        type="submit"
                        form={formId}
                        loading={processing}
                        disabled={processing}
                    >
                        {submitLabel ?? $t('common.save')}
                    </Button>
                </div>
            </footer>
        </DialogPrimitive.Content>
    </DialogPrimitive.Portal>
</DialogPrimitive.Root>

<ConfirmDialog
    open={confirmClose}
    title={$t('common.unsaved_changes')}
    description={$t('common.unsaved_changes_hint')}
    confirmLabel={$t('common.discard_changes')}
    cancelLabel={$t('common.keep_editing')}
    oncancel={() => (confirmClose = false)}
    onconfirm={confirmDiscard}
/>
