<script lang="ts">
    import { page } from '@inertiajs/svelte';
    import { tick } from 'svelte';

    /**
     * A11y (волна 19, WCAG 3.3.1): после ответа с ошибками фокус — на первое
     * поле с ошибкой, плюс `aria-invalid`/`aria-describedby`.
     *
     * Inertia сам этого не делает; без фокуса скринридер не узнает, что форма
     * вернулась с ошибками. Ошибки приходят в `page.props.errors` (в т.ч. после
     * redirect back из Fortify — это не 4xx, поэтому событие `router.error`
     * тут не срабатывает). Компонент пустой и монтируется в лейаутах.
     */
    let lastSignature = '';

    $effect(() => {
        const errors = (page.props.errors ?? {}) as Record<string, string>;
        const fields = Object.keys(errors);
        const signature = fields.slice().sort().join('|');

        if (signature === '' || signature === lastSignature) {
            return;
        }

        lastSignature = signature;
        const field = fields[0];

        void tick().then(() => {
            const element = document.querySelector<HTMLElement>(
                `[name="${CSS.escape(field)}"], #${CSS.escape(field)}`,
            );

            if (element === null) {
                return;
            }

            element.setAttribute('aria-invalid', 'true');

            const errorId = `${field}-error`;

            if (document.getElementById(errorId) !== null) {
                element.setAttribute('aria-describedby', errorId);
            }

            element.focus();
        });
    });
</script>
