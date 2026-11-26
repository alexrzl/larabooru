import { router } from '@inertiajs/svelte';

/**
 * Модальные формы живут в query-параметрах (согласовано 2026-11-26):
 * `?modal=create`, `?modal=edit`, `?modal=delete` (+ `id` там, где страница
 * не содержит сущность в пути). Так работают deep link и кнопка «назад»,
 * а состояние списка сохраняется (`preserveState`/`preserveScroll`).
 */
export type ModalName = 'create' | 'edit' | 'delete';

export interface ModalState {
    name: ModalName | null;
    id: string | null;
}

const NAMES: readonly ModalName[] = ['create', 'edit', 'delete'];

export function readModal(url: string): ModalState {
    const params = new URL(url, 'http://localhost').searchParams;
    const name = params.get('modal');

    return {
        name: NAMES.includes(name as ModalName) ? (name as ModalName) : null,
        id: params.get('id'),
    };
}

export function openModal(name: ModalName, id?: string): void {
    const url = new URL(window.location.href);
    url.searchParams.set('modal', name);

    if (id !== undefined) {
        url.searchParams.set('id', id);
    } else {
        url.searchParams.delete('id');
    }

    // push: «назад» закрывает окно и возвращает список без query.
    router.visit(url.pathname + url.search, {
        preserveScroll: true,
        preserveState: true,
    });
}

export function closeModal(): void {
    const url = new URL(window.location.href);
    url.searchParams.delete('modal');
    url.searchParams.delete('id');

    // replace: закрытие не добавляет лишнюю запись в историю.
    router.visit(url.pathname + url.search, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}
