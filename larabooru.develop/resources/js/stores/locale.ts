import { page, router } from '@inertiajs/svelte';
import { writable } from 'svelte/store';

/**
 * Локализация (TZ_AI 1.3).
 *
 * Сервер отдаёт shared props `locale` и `translations` (HandleInertiaRequests):
 * плоский словарь вида `{ 'common.welcome' => 'Добро пожаловать' }`.
 *
 * F4 (волна 4): `t` — стор, который **пересобирается при каждой навигации
 * Inertia**, а не читает props только в момент первого рендера. Раньше `$t(...)`
 * брал `page.props.translations` при вызове, но сам стор не переиздавался:
 * без переключателя языка это было латентно, а при его появлении переводы
 * остались бы старыми до перезагрузки.
 */

export type Translations = Record<string, string>;

export type Replacements = Record<string, string | number>;

export type Translator = (key: string, replacements?: Replacements) => string;

/** Текущая локаль из shared props. */
export function currentLocale(): string {
    return (page.props.locale as string | undefined) ?? 'ru';
}

/** Словарь переводов из shared props (на момент вызова, без подписки). */
export function currentTranslations(): Translations {
    return (page.props.translations as Translations | undefined) ?? {};
}

/** Подстановки `:name` в строку словаря; отсутствующий ключ → сам ключ. */
function render(
    translations: Translations,
    key: string,
    replacements: Replacements = {},
): string {
    const value = translations[key] ?? key;

    return Object.entries(replacements).reduce(
        (result, [name, replacement]) =>
            result.split(`:${name}`).join(String(replacement)),
        value,
    );
}

function makeTranslator(translations: Translations): Translator {
    return (key, replacements = {}) => render(translations, key, replacements);
}

/**
 * Перевод по ключу `common.welcome` без подписки (для колбэков и утилит).
 * В разметке используйте `$t('…')` — он реактивен.
 */
export function translate(
    key: string,
    replacements: Replacements = {},
): string {
    return render(currentTranslations(), key, replacements);
}

/**
 * Стор-обёртка: позволяет писать перевод прямо в разметке — `{$t('common.welcome')}`.
 * Значение стора — функция, поэтому `$t('...')` работает как обычный вызов.
 *
 * Пересборка: `success` срабатывает после каждого Inertia-ответа (props уже
 * обновлены), `navigate` — на SPA-переходе; оба вызова идемпотентны.
 */
export const t = writable<Translator>(makeTranslator(currentTranslations()));

const refreshTranslator = (): void => {
    t.set(makeTranslator(currentTranslations()));
};

router.on('success', refreshTranslator);
router.on('navigate', refreshTranslator);
