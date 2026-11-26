import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { login } from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Dev-Фаза 13, батч 3: загрузка поста в модальном окне (`/posts?modal=create`),
 * ESC и переход к загруженному посту.
 */
test('пост: загрузка в модальном окне', async ({ page, request }) => {
    await login(page, 'test@example.com', 'password');

    await page.goto('/posts?modal=create', { waitUntil: 'domcontentloaded' });

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole('heading')).toContainText('Загрузить пост');

    const tag = `e2e_modal_${Date.now()}`;
    await page.locator('input[type=file]').setInputFiles(fixture('sample.png'));
    await page.locator('#post-tags').fill(tag);
    await page.locator('#post-tags').press('Enter');

    await dialog.getByRole('button', { name: /Загрузить пост/ }).click();

    // После загрузки страница уходит с `?modal=create` (редирект контроллера).
    await expect(page).not.toHaveURL(/\?modal=create/, { timeout: 60_000 });

    // Пост с тегом доступен через API (обработка асинхронная — ждём).
    await expect
        .poll(
            async () => {
                const response = await request.get(`/api/v1/posts?tags=${tag}`);

                if (!response.ok()) {
                    return 0;
                }

                const body = (await response.json()) as { data?: unknown[] };

                return body.data?.length ?? 0;
            },
            { timeout: 90_000 },
        )
        .toBeGreaterThan(0);
});
