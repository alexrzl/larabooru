import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { login, uniqueTag, uploadPost, waitForPost } from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Волна 10: состав пула и связь «родитель/дочерние».
 *
 * Сценарий:
 * 1) добавить пост в пул по **ULID** (раньше форма обещала ULID, а валидация
 *    принимала только integer — было 422);
 * 2) убрать пост из пула кнопкой на карточке + подтверждением, счётчик и список
 *    обновляются;
 * 3) в модалке редактирования поста задать родителя по ULID — на странице поста
 *    появляется полоса родства с подписью «родитель»;
 * 4) на 375 px чипы родства — действия: «Дочерних: N» раскрывает ленту,
 *    «Ещё вариантов: N» ведёт на родительский пост (решение владельца 2026-12-03).
 *
 * Посты и пул создаются внутри теста (уникальные теги), чужие данные не трогаем.
 */
test('пул: добавление по ULID, удаление и родитель поста', async ({
    page,
    request,
}) => {
    await login(page, 'test@example.com', 'password');

    const tagA = uniqueTag('e2e_pool_a');
    const tagB = uniqueTag('e2e_pool_b');

    await uploadPost(page, fixture('sample.png'), tagA);
    const first = await waitForPost(request, tagA);

    await uploadPost(page, fixture('sample.png'), tagB);
    const second = await waitForPost(request, tagB);

    expect(first.id).not.toBe(second.id);

    // --- Пул ---
    await page.goto('/pools?modal=create', { waitUntil: 'domcontentloaded' });
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();

    const poolName = `E2E состав ${Date.now()}`;
    await page.locator('#pool-name').fill(poolName);
    await dialog.getByRole('button', { name: 'Создать' }).click();

    await page.waitForURL(/\/pools\/[0-9A-Z]{26}$/, {
        waitUntil: 'domcontentloaded',
        timeout: 60_000,
    });
    await expect(page.getByRole('heading', { name: poolName })).toBeVisible();

    // Добавление по ULID — это и есть регресс на исправленный `AddPostToPoolRequest`.
    await page.locator('#pool-post-id').fill(first.ulid);
    await page.getByRole('button', { name: 'Добавить пост' }).click();
    await expect(page.locator('[data-slot="post-card"]')).toHaveCount(1, {
        timeout: 60_000,
    });

    // Добавление второго по id — оба пути валидации.
    await page.locator('#pool-post-id').fill(String(second.id));
    await page.getByRole('button', { name: 'Добавить пост' }).click();
    await expect(page.locator('[data-slot="post-card"]')).toHaveCount(2, {
        timeout: 60_000,
    });

    // Удаление: кнопка на карточке + подтверждение.
    await page.locator('[data-test="pool-remove-post"]').first().click();

    const confirm = page.getByRole('dialog');
    await expect(confirm).toBeVisible();
    await confirm.getByRole('button', { name: 'Убрать из пула' }).click();

    await expect(page.locator('[data-slot="post-card"]')).toHaveCount(1, {
        timeout: 60_000,
    });
    await expect(page.getByRole('heading', { name: poolName })).toBeVisible();

    // --- Родитель поста ---
    await page.goto(`/posts/${second.id}?modal=edit`, {
        waitUntil: 'domcontentloaded',
    });

    const parentField = page.locator('#edit-parent');
    await expect(parentField).toBeVisible({ timeout: 60_000 });

    await parentField.fill(first.ulid);
    const secondSaved = page.waitForResponse(
        (response) =>
            response.request().method() === 'PATCH' &&
            response.url().includes(`/posts/${second.ulid}`),
    );
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await secondSaved;

    // После сохранения модалка остаётся; уходим на страницу поста напрямую.
    await page.goto(`/posts/${second.id}`, { waitUntil: 'domcontentloaded' });

    const rail = page.locator('[data-slot="post-rail"]');
    await expect(rail).toBeVisible({ timeout: 60_000 });
    await expect(rail).toContainText('Родительский пост');
    await expect(
        rail
            .locator('[data-slot="rail-caption"]')
            .filter({ hasText: 'родитель' }),
    ).toHaveCount(1);

    // --- Третий пост в качестве второго ребёнка (для «Ещё вариантов») ---
    const tagC = uniqueTag('e2e_pool_c');
    await uploadPost(page, fixture('sample.png'), tagC);
    const third = await waitForPost(request, tagC);

    await page.goto(`/posts/${third.id}?modal=edit`, {
        waitUntil: 'domcontentloaded',
    });
    await page.locator('#edit-parent').fill(first.ulid);
    const thirdSaved = page.waitForResponse(
        (response) =>
            response.request().method() === 'PATCH' &&
            response.url().includes(`/posts/${third.ulid}`),
    );
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await thirdSaved;

    // --- Мобильные чипы родства: счётчики стали действиями ---
    await page.setViewportSize({ width: 375, height: 812 });

    // Родитель с двумя детьми: «Дочерних: 2» раскрывает ленту с миниатюрами.
    // Доступное имя — aria-label «Дочерних: 2 — показать».
    await page.goto(`/posts/${first.id}`, { waitUntil: 'domcontentloaded' });
    const childrenChip = page.getByRole('button', {
        name: /Дочерних: 2/,
    });
    await expect(childrenChip).toBeVisible({ timeout: 60_000 });
    await expect(childrenChip).toHaveAttribute('aria-expanded', 'false');

    await childrenChip.click();
    await expect(childrenChip).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#post-rail-mobile')).toBeVisible();
    // Считаем только подписи в раскрытой мобильной ленте: десктопный блок
    // (hidden md:flex) тоже в DOM и содержит те же миниатюры.
    await expect(
        page.locator('#post-rail-mobile [data-slot="rail-caption"]'),
    ).toHaveCount(2);

    // Ребёнок: «Ещё вариантов: 1» ведёт на родительский пост.
    await page.goto(`/posts/${second.id}`, { waitUntil: 'domcontentloaded' });
    const siblingsChip = page.getByRole('link', {
        name: /ещё вариантов 1/,
    });
    await expect(siblingsChip).toBeVisible({ timeout: 60_000 });
    // `Link` Inertia отдаёт абсолютный href — сверяем хвост пути.
    await expect(siblingsChip).toHaveAttribute(
        'href',
        new RegExp(`/posts/${first.id}$`),
    );

    await siblingsChip.click();
    await page.waitForURL(new RegExp(`/posts/${first.id}$`), {
        waitUntil: 'domcontentloaded',
        timeout: 60_000,
    });
});
