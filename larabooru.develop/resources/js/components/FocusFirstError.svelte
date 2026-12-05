<script lang="ts">
    import { page } from '@inertiajs/svelte';

    /**
     * A11y (волна 19, WCAG 3.3.1): после ответа с ошибками фокус — на первое
     * поле с ошибкой, плюс `aria-invalid` на всех полях с ошибками и
     * `aria-describedby` на сообщение (если у него есть id).
     *
     * Inertia сам этого не делает; без фокуса скринридер не узнает, что форма
     * вернулась с ошибками. Ошибки приходят в `page.props.errors`, в т.ч. после
     * redirect back из Fortify — это не 4xx, поэтому событие `router.error`
     * здесь не срабатывает.
     *
     * Дедупликация — по объекту `errors`, а не по набору имён: повторная
     * попытка с той же ошибкой приходит новым объектом и должна снова
     * поставить фокус. Фоновые обновления с тем же объектом фокус не трогают.
     */
    let lastErrors: unknown = null;
    let marked: HTMLElement[] = [];

    $effect(() => {
        const errors = (page.props.errors ?? {}) as Record<string, string>;
        const fields = Object.keys(errors);

        if (fields.length === 0) {
            lastErrors = null;
            clearInvalid();

            return;
        }

        if (errors === lastErrors) {
            return;
        }

        lastErrors = errors;

        // Два кадра: props обновляются до перерисовки формы, а `tick()` здесь
        // флашит только этот пустой компонент.
        requestAnimationFrame(() => {
            requestAnimationFrame(() => {
                clearInvalid();

                const first = focusField(fields[0]);

                for (const field of fields.slice(1)) {
                    const element = findField(field);

                    if (element !== null) {
                        element.setAttribute('aria-invalid', 'true');
                        marked.push(element);
                    }
                }

                first?.focus();
            });
        });
    });

    function clearInvalid(): void {
        for (const element of marked) {
            element.removeAttribute('aria-invalid');
        }

        marked = [];
    }

    /** Имя поля Laravel → `name` в DOM: `ids.0` → `ids[0]`, `a.b.c` → `a[b][c]`. */
    function domName(field: string): string {
        const [head, ...rest] = field.split('.');

        return rest.length === 0
            ? field
            : head + rest.map((part) => `[${part}]`).join('');
    }

    function findField(field: string): HTMLElement | null {
        const name = domName(field);
        const selectors = [
            `[name="${CSS.escape(name)}"]`,
            `#${CSS.escape(field)}`,
        ];

        for (const selector of selectors) {
            const element = document.querySelector<HTMLElement>(selector);

            if (element !== null) {
                return element;
            }
        }

        return null;
    }

    function focusField(field: string): HTMLElement | null {
        const element = findField(field);

        if (element === null) {
            return null;
        }

        element.setAttribute('aria-invalid', 'true');
        marked.push(element);

        // id сообщения: `FormField` даёт `<for>-error`, точечные ключи — по `domName`.
        const describedBy = [`${field}-error`, `${domName(field)}-error`]
            .map((id) => document.getElementById(id))
            .find((node) => node !== null);

        if (describedBy !== null && describedBy !== undefined) {
            const existing = element.getAttribute('aria-describedby');
            const ids = new Set(
                (existing ?? '').split(/\s+/).filter((value) => value !== ''),
            );
            ids.add(describedBy.id);

            element.setAttribute('aria-describedby', [...ids].join(' '));
        }

        return element;
    }
</script>
