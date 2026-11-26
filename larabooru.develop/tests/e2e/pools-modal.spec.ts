import { expect, test } from '@playwright/test';
import { login } from './support/actions';

/**
 * Dev-Фаза 13: модальные формы (согласовано 2026-11-26).
 * Пилот — пулы: создание со списка (`?modal=create`) и редактирование
 * со страницы пула (`?modal=edit`), ESC/«назад» и защита от потери данных.
 */
test('пул: создание в модальном окне и ESC', async ({ page }) => {
    await login(page, 'test@example.com', 'password');

    await page.goto('/pools?modal=create', { waitUntil: 'domcontentloaded' });

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(
        dialog.getByRole('heading', { name: 'Новый пул' }),
    ).toBeVisible();

    // ESC закрывает окно и убирает query (replace: без лишней записи истории).
    await page.keyboard.press('Escape');
    await expect(page).toHaveURL(/\/pools$/);
    await expect(page.getByRole('dialog')).toHaveCount(0);

    // Открытие кнопкой и сохранение.
    await page.getByRole('button', { name: 'Новый пул' }).click();
    await expect(page.getByRole('dialog')).toBeVisible();

    const name = `E2E пул ${Date.now()}`;
    await page.locator('#pool-name').fill(name);
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Создать' })
        .click();

    // Сервер редиректит на страницу нового пула без query.
    await expect(page).toHaveURL(/\/pools\/[0-9A-Z]{26}$/, { timeout: 60_000 });
    await expect(page.getByRole('heading', { name })).toBeVisible();
});

test('пул: редактирование в модальном окне и защита от потери данных', async ({
    page,
}) => {
    await login(page, 'test@example.com', 'password');

    const created = `E2E пул ${Date.now()}`;
    await page.goto('/pools?modal=create', { waitUntil: 'domcontentloaded' });
    await page.locator('#pool-name').fill(created);
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Создать' })
        .click();
    await expect(page).toHaveURL(/\/pools\/[0-9A-Z]{26}$/, { timeout: 60_000 });

    // Редактирование: поле заполнено текущим именем.
    await page.getByRole('button', { name: 'Редактировать' }).click();
    await expect(page).toHaveURL(/\?modal=edit$/);
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(page.locator('#pool-name')).toHaveValue(created);

    // Изменённое поле + ESC → подтверждение, окно не закрывается.
    await page.locator('#pool-name').fill(`${created} (изм.)`);
    await page.keyboard.press('Escape');
    await expect(page.getByText('Есть несохранённые изменения')).toBeVisible();
    await page
        .getByRole('button', { name: 'Продолжить редактирование' })
        .click();
    await expect(page.locator('#pool-name')).toHaveValue(`${created} (изм.)`);

    // Сохранение → страница пула без query, имя обновилось.
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Сохранить' })
        .click();
    await expect(page).toHaveURL(/\/pools\/[0-9A-Z]{26}$/, { timeout: 60_000 });
    await expect(
        page.getByRole('heading', { name: `${created} (изм.)` }),
    ).toBeVisible();
});
