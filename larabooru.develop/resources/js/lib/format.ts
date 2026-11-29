/**
 * Форматирование размеров (S3): `formatBytes` жил только в `posts/Show.svelte`,
 * а `UploadZone`/модалки сравнивали лимиты из props — теперь один модуль.
 */

const UNITS = ['Б', 'КБ', 'МБ', 'ГБ'];

/** Размер в человеческом виде: 524 КБ / 2.43 МБ. */
export function formatBytes(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined || bytes <= 0) {
        return '—';
    }

    if (bytes < 1024) {
        return `${bytes} ${UNITS[0]}`;
    }

    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(0)} ${UNITS[1]}`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} ${UNITS[2]}`;
}

/**
 * Строка лимита из настроек (`50M`, `1G`, `800K` — `MediaSettings` на сервере)
 * в байты. `null` — значение не распознано, проверять лимит нельзя.
 */
export function parseBytes(value: string): number | null {
    const match = /^(\d+(?:[.,]\d+)?)\s*([kmg]?)b?$/i.exec(value.trim());

    if (match === null) {
        return null;
    }

    const amount = Number(match[1].replace(',', '.'));
    const multiplier: Record<string, number> = {
        '': 1,
        k: 1024,
        m: 1024 * 1024,
        g: 1024 * 1024 * 1024,
    };

    const factor = multiplier[match[2].toLowerCase()];

    return factor === undefined || Number.isNaN(amount)
        ? null
        : Math.round(amount * factor);
}
