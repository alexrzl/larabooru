/**
 * Относительное время для блока информации о посте: «2 часа назад».
 *
 * Использует Intl.RelativeTimeFormat, поэтому текст локализуется без отдельных
 * ключей перевода. Порядок: минуты → часы → дни → месяцы → годы.
 *
 * `now` передаётся извне (`tickingNow`), чтобы подпись обновлялась по таймеру:
 * без него функция считается от текущего момента и замирает до перезагрузки.
 */
export function relativeTime(
    iso: string | null,
    locale = 'ru',
    now = Date.now(),
): string {
    if (iso === null || iso === '') {
        return '';
    }

    const date = new Date(iso);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const diffSeconds = Math.round((date.getTime() - now) / 1000);
    const formatter = new Intl.RelativeTimeFormat(locale, { numeric: 'auto' });

    const steps: { unit: Intl.RelativeTimeFormatUnit; seconds: number }[] = [
        { unit: 'minute', seconds: 60 },
        { unit: 'hour', seconds: 3600 },
        { unit: 'day', seconds: 86400 },
        { unit: 'month', seconds: 2592000 },
        { unit: 'year', seconds: 31536000 },
    ];

    let chosen = steps[0];

    for (const step of steps) {
        if (Math.abs(diffSeconds) >= step.seconds) {
            chosen = step;
        }
    }

    return formatter.format(
        Math.round(diffSeconds / chosen.seconds),
        chosen.unit,
    );
}
