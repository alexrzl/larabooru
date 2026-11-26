import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import {
    login,
    openPost,
    register,
    uniqueTag,
    uploadPost,
    waitForPost,
} from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Dev-Фаза 11, сценарий 3: жалоба пользователя → разрешение админом.
 * Проверяет путь `PostFlagged` → очередь модерации → `ResolveFlagAction`.
 *
 * Страница `/admin/flagged` — обычная Blade/Inertia-страница с таблицей
 * (корневой `data-page` у неё `app`, поэтому ищем по заголовку и таблице).
 */
test('модерация: жалоба → разрешение', async ({ browser, request }) => {
    const tag = uniqueTag('e2e_mod');
    const reason = `E2E жалоба ${Date.now()}`;
    const userContext = await browser.newContext();
    const adminContext = await browser.newContext();
    const userPage = await userContext.newPage();
    const adminPage = await adminContext.newPage();

    try {
        await register(userPage);
        await uploadPost(userPage, fixture('sample.png'), tag);
        const post = await waitForPost(request, tag);

        await openPost(userPage, post.ulid);
        await userPage.getByRole('button', { name: 'Пожаловаться' }).click();
        await userPage.locator('[role=dialog] textarea').fill(reason);
        await userPage
            .getByRole('button', { name: 'Отправить жалобу' })
            .click();

        // Админ видит жалобу в очереди и закрывает её без удаления поста.
        await login(adminPage, 'test@example.com', 'password');
        await adminPage.goto('/admin/flagged', {
            waitUntil: 'domcontentloaded',
        });
        await expect(
            adminPage.getByRole('heading', { name: 'Жалобы' }),
        ).toBeVisible();

        const row = adminPage.locator('tr', { hasText: reason });
        await expect(row).toBeVisible({ timeout: 30_000 });
        await row.getByRole('button', { name: 'Решить' }).click();

        await expect(adminPage.locator('tr', { hasText: reason })).toHaveCount(
            0,
            {
                timeout: 30_000,
            },
        );
    } finally {
        await userContext.close();
        await adminContext.close();
    }
});
