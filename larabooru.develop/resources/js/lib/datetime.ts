import { currentLocale } from '@/stores/locale';

/**
 * Единый формат дат и времени в интерфейсе (V3, S3).
 *
 * До этого модуля каждый компонент форматировал дату сам (`toLocaleString()`
 * без локали в 12 файлах), поэтому одна и та же дата на одной странице
 * выглядела по-разному: «28.11.2026, 18:04:11», «2026-11-28T18:04:11+00:00»
 * и относительное время. Здесь один формат на всё приложение, локаль — из
 * shared props `locale` (`ru` → `ru-RU`, `en` → `en-US`).
 */

/** Локаль приложения в виде BCP-47 тега для `Intl`. */
export function intlLocale(locale?: string): string {
    return (locale ?? currentLocale()) === 'en' ? 'en-US' : 'ru-RU';
}

/** Разбор значения из props (ISO-8601) в `Date`; `null` — невалидная дата. */
export function parseDate(value: string | null | undefined): Date | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

/**
 * Дата и время: «28 ноября 2026 г., 18:04» (ru) / «November 28, 2026, 6:04 PM» (en).
 */
export function formatDateTime(
    value: string | null | undefined,
    locale?: string,
): string {
    const date = parseDate(value);

    if (date === null) {
        return '';
    }

    return new Intl.DateTimeFormat(intlLocale(locale), {
        dateStyle: 'long',
        timeStyle: 'short',
    }).format(date);
}

/** Только дата, без времени: «28 нояб. 2026 г.» / «Nov 28, 2026». */
export function formatDate(
    value: string | null | undefined,
    locale?: string,
): string {
    const date = parseDate(value);

    if (date === null) {
        return '';
    }

    return new Intl.DateTimeFormat(intlLocale(locale), {
        dateStyle: 'medium',
    }).format(date);
}

/**
 * Значение для атрибута `<time datetime="…">` — всегда машинный ISO-8601,
 * даже когда пользователь видит локализованный текст.
 */
export function dateTimeAttr(
    value: string | null | undefined,
): string | undefined {
    const date = parseDate(value);

    return date === null ? undefined : date.toISOString();
}
