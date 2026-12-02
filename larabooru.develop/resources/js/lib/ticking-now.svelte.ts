/**
 * Тикающее «сейчас» для относительного времени: «2 часа назад» обновляется
 * раз в минуту без перезагрузки страницы (2026-12-02).
 *
 * Пока вкладка скрыта, состояние не меняется (нет лишних перерисовок), а при
 * возврате время пересчитывается сразу. Таймер снимается вместе с компонентом.
 *
 * Внимание: вызывать только во время инициализации компонента — фабрика
 * создаёт `$effect`, и вне контекста компонента он не привяжется к его
 * жизненному циклу.
 */
export type TickingNow = {
    readonly now: number;
};

export function tickingNow(intervalMs = 60_000): TickingNow {
    let now = $state(Date.now());

    $effect(() => {
        const refresh = (): void => {
            if (!document.hidden) {
                now = Date.now();
            }
        };

        const timer = setInterval(refresh, intervalMs);
        document.addEventListener('visibilitychange', refresh);

        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', refresh);
        };
    });

    return {
        get now() {
            return now;
        },
    };
}
