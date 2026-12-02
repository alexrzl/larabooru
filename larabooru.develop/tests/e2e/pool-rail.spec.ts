import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { login, uniqueTag, uploadPost, waitForPost } from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Волна 9: полоса пула и родственных постов на странице поста.
 *
 * Сценарий: два поста → публичный пул → на странице первого поста полоса
 * показывает пул (позиция «1 из 2», текущая миниатюра обведена), переход по
 * миниатюре ведёт с `?pool=`, «×» скрывает полосу и это помнится после reload,
 * «Показать полосу» возвращает её, на 375 px полоса свёрнута и раскрывается.
 * Родство (parent/children) покрыто Pest `PostRailTest` — в e2e не дублируем.
 */
test('полоса пула: позиция, переход, скрытие и мобильное раскрытие', async ({
    page,
    request,
}) => {
    // Стафф-аккаунт из сидов: умеет создавать пулы и загружать посты.
    await login(page, 'test@example.com', 'password');

    const tagA = uniqueTag('e2e_rail_a');
    const tagB = uniqueTag('e2e_rail_b');

    await uploadPost(page, fixture('sample.png'), tagA);
    const first = await waitForPost(request, tagA);

    await uploadPost(page, fixture('sample.png'), tagB);
    const second = await waitForPost(request, tagB);

    expect(first.id).not.toBe(second.id);

    // Пул через модалку: после сохранения сервер ведёт на страницу пула.
    await page.goto('/pools?modal=create', { waitUntil: 'domcontentloaded' });

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();

    const poolName = `E2E полоса ${Date.now()}`;
    await page.locator('#pool-name').fill(poolName);
    await dialog.getByRole('button', { name: 'Создать' }).click();

    await page.waitForURL(/\/pools\/[0-9A-Z]{26}$/, {
        waitUntil: 'domcontentloaded',
        timeout: 60_000,
    });
    await expect(page.getByRole('heading', { name: poolName })).toBeVisible();

    // Добавляем оба поста по числовому id (форма на странице пула).
    // ULID форма обещает в подсказке, но `AddPostToPoolRequest` принимает только
    // integer — известный баг, вынесен в TODO.md (2026-12-02).
    for (const [index, post] of [first, second].entries()) {
        await page.locator('#pool-post-id').fill(String(post.id));
        await page.getByRole('button', { name: 'Добавить пост' }).click();
        await expect(page.locator('[data-slot="post-card"]')).toHaveCount(
            index + 1,
            { timeout: 60_000 },
        );
    }

    // Страница первого поста: полоса показывает пул и позицию.
    await page.goto(`/posts/${first.id}`, { waitUntil: 'domcontentloaded' });

    const rail = page.locator('[data-slot="post-rail"]');
    await expect(rail).toBeVisible({ timeout: 60_000 });
    await expect(rail).toContainText(poolName);
    await expect(rail).toContainText('1 из 2');
    await expect(
        rail.locator('[data-slot="rail-thumb-current"]'),
    ).toHaveAttribute('aria-current', 'page');

    // Переход по миниатюре соседа — с контекстом пула.
    const other = rail.locator('[data-slot="rail-thumb"]').first();
    await expect(other).toHaveAttribute('href', /\?pool=/);

    await other.click();
    await page.waitForURL(/\/posts\/\d+\?pool=/, {
        waitUntil: 'domcontentloaded',
        timeout: 60_000,
    });
    await expect(page.locator('[data-slot="post-rail"]')).toContainText(
        '2 из 2',
    );

    // «×» скрывает полосу и выбор переживает перезагрузку.
    await page
        .locator('[data-test="rail-hide"]')
        .filter({ visible: true })
        .first()
        .click();

    await expect(page.locator('[data-slot="post-rail"]')).toHaveCount(0);

    await page.reload({ waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-slot="post-rail"]')).toHaveCount(0);

    // Возврат полосы — строкой на её же месте, без прокрутки к «Опциям»
    // (замечание владельца 2026-12-02). Пункта в «Опциях» больше нет.
    const restore = page.locator('[data-test="rail-restore"]');
    await expect(restore).toBeVisible();
    await expect(restore).toBeInViewport();
    await expect(page.locator('[data-test="rail-show"]')).toHaveCount(0);

    await restore.click();
    await expect(page.locator('[data-slot="post-rail"]')).toBeVisible();

    // Мобильный вид: свёрнутая строка, «▾» раскрывает ленту.
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto(`/posts/${first.id}`, { waitUntil: 'domcontentloaded' });

    const expand = page.locator('[aria-controls="post-rail-mobile"]');
    await expect(expand).toBeVisible({ timeout: 60_000 });
    await expect(expand).toHaveAttribute('aria-expanded', 'false');

    await expand.click();
    await expect(expand).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#post-rail-mobile')).toBeVisible();
});
