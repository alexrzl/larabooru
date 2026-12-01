import { expect, test } from '@playwright/test';
import { register } from './support/actions';

/**
 * Страница уведомлений (волна 7, 2026-12-01).
 *
 * Смок на новом аккаунте (уведомлений нет): колокольчик в шапке ведёт на
 * `/notifications`, страница рендерится, фильтр «Непрочитанные» переключается.
 * Данные (список/пагинация/«прочитано») проверяет Pest — см.
 * `tests/Feature/Notifications/NotificationPageTest.php`.
 *
 * Dev-сервер компилирует модуль страницы при первом заходе, поэтому сначала
 * прогреваем `/notifications` полной загрузкой: иначе Inertia-переход по клику
 * ждёт динамический импорт десятки секунд, а повторные клики отменяют визит.
 */
test('колокольчик ведёт на страницу уведомлений, фильтры работают', async ({
    page,
}) => {
    test.setTimeout(300_000);

    await register(page);

    // Прогрев страницы (заодно проверка прямого захода).
    await page.goto('/notifications', { waitUntil: 'load', timeout: 180_000 });
    await expect(page.locator('[data-page="notifications-index"]')).toBeVisible(
        {
            timeout: 120_000,
        },
    );
    await expect(
        page.locator('[data-test="notifications-empty"]'),
    ).toBeVisible();

    // Колокольчик → «Все уведомления». Клик по колокольчику может попасть в
    // «мёртвую» кнопку до гидрирования — повторяем только открытие меню.
    await page.goto('/', { waitUntil: 'load', timeout: 120_000 });

    await expect(async () => {
        if (
            (await page.locator('[data-test="notifications-all"]').count()) ===
            0
        ) {
            await page.locator('[data-test="notifications-bell"]').click();
        }

        await expect(
            page.locator('[data-test="notifications-all"]'),
        ).toBeVisible({ timeout: 5_000 });
    }).toPass({ timeout: 60_000 });

    await page.locator('[data-test="notifications-all"]').click();
    await expect(page).toHaveURL(/\/notifications$/, { timeout: 120_000 });

    // Фильтр «Непрочитанные» и обратно.
    await page.locator('[data-test="notifications-filter-unread"]').click();
    await expect(page).toHaveURL(/\/notifications\?filter=unread/, {
        timeout: 60_000,
    });
    await expect(
        page.locator('[data-test="notifications-empty"]'),
    ).toBeVisible();

    await page.locator('[data-test="notifications-filter-all"]').click();
    await expect(page).toHaveURL(/\/notifications$/, { timeout: 60_000 });
});
