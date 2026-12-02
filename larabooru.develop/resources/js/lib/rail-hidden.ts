/**
 * Видимость полосы пула на странице поста (волна 9).
 *
 * «×» убирает полосу, и выбор помнится между постами и перезагрузками
 * (согласовано 2026-12-02). Вернуть — пункт «Показать полосу пула» в меню поста.
 */
const STORAGE_KEY = 'post_rail_hidden_v1';

/** Скрыта ли полоса. На сервере (SSR) — никогда не скрыта. */
export function isRailHidden(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    try {
        return window.localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        // Приватный режим/заблокированное хранилище — не критично.
        return false;
    }
}

/** Запомнить выбор «скрыть/показать». */
export function setRailHidden(hidden: boolean): void {
    if (typeof window === 'undefined') {
        return;
    }

    try {
        if (hidden) {
            window.localStorage.setItem(STORAGE_KEY, '1');
        } else {
            window.localStorage.removeItem(STORAGE_KEY);
        }
    } catch {
        // см. выше — молча живём без запоминания.
    }
}
