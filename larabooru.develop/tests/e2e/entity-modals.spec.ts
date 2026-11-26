import { expect, test } from '@playwright/test';
import { login } from './support/actions';

/**
 * Dev-Фаза 13: модальные формы батча 2 (художники, форум, DMail, теги, баны).
 * Сквозная проверка на художниках: создание со списка и редактирование
 * со страницы художника; остальные формы используют тот же `EntityModal`.
 */
test('художник: создание и редактирование в модальном окне', async ({
    page,
}) => {
    await login(page, 'test@example.com', 'password');

    const name = `e2e_artist_${Date.now()}`;

    await page.goto('/artists?modal=create', { waitUntil: 'domcontentloaded' });

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('heading')).toContainText('Художники');

    await page.locator('#artist-name').fill(name);
    await page.locator('#artist-urls').fill('https://example.com/e2e');
    await dialog.getByRole('button', { name: 'Создать' }).click();

    // После сохранения — страница художника без query.
    await expect(page).toHaveURL(/\/artists\/[0-9A-Z]{26}$/, {
        timeout: 60_000,
    });
    await expect(page.getByRole('heading', { name })).toBeVisible();
    await expect(page.getByText('example.com/e2e')).toBeVisible();

    // Редактирование в модалке: имя предзаполнено, сохранение обновляет страницу.
    await page.getByRole('button', { name: 'Редактировать' }).click();
    await expect(page).toHaveURL(/\?modal=edit$/);

    const editDialog = page.getByRole('dialog');
    await expect(editDialog).toBeVisible();
    await expect(page.locator('#artist-name')).toHaveValue(name);

    await page.locator('#artist-name').fill(`${name}_upd`);
    await editDialog.getByRole('button', { name: 'Сохранить' }).click();

    await expect(page).toHaveURL(/\/artists\/[0-9A-Z]{26}$/, {
        timeout: 60_000,
    });
    await expect(
        page.getByRole('heading', { name: `${name}_upd` }),
    ).toBeVisible();
});
