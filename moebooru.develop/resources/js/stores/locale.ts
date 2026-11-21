import { page } from '@inertiajs/svelte';
import { writable } from 'svelte/store';

/**
 * Локализация (TZ_AI 1.3).
 *
 * Сервер отдаёт shared props `locale` и `translations` (HandleInertiaRequests):
 * плоский словарь вида `{ 'common.welcome': 'Добро пожаловать' }`.
 */

export type Translations = Record<string, string>;

export type Replacements = Record<string, string | number>;

export type Translator = (key: string, replacements?: Replacements) => string;

/** Текущая локаль из shared props. */
export function currentLocale(): string {
    return (page.props.locale as string | undefined) ?? 'ru';
}

/** Словарь переводов из shared props. */
export function currentTranslations(): Translations {
    return (page.props.translations as Translations | undefined) ?? {};
}

/**
 * Перевод по ключу `common.welcome`.
 * Если ключа нет — возвращает сам ключ (fallback на ключ).
 * Подстановки: `translate('common.footer', { year: 2026 })` → `:year` → `2026`.
 */
export function translate(
    key: string,
    replacements: Replacements = {},
): string {
    const value = currentTranslations()[key] ?? key;

    return Object.entries(replacements).reduce(
        (result, [name, replacement]) =>
            result.split(`:${name}`).join(String(replacement)),
        value,
    );
}

/**
 * Стор-обёртка: позволяет писать перевод прямо в разметке — `{$t('common.welcome')}`.
 * Значение стора — функция, поэтому `$t('...')` работает как обычный вызов.
 * Сеттер намеренно не используется: словарь приходит из props при навигации Inertia.
 */
export const t = writable<Translator>(translate);
