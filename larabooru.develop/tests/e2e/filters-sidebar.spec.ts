import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import {
    register,
    uniqueTag,
    uploadPost,
    waitForPost,
} from './support/actions';

/**
 * Регресс к замечанию владельца 2026-11-30: «Очистил отбор тегов, а в sidebar
 * отбор остался». Подсветка отбора в сайдбаре должна выводиться из props
 * (`filters.tags`), а не из локального состояния, переживающего очистку.
 */
const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

const selectedRows = (page: import('@playwright/test').Page) =>
    page.locator(
        '[data-slot="sidebar-tag"] [data-test="sidebar-tag-name"][aria-current="true"]',
    );

const excludedRows = (page: import('@playwright/test').Page) =>
    page.locator(
        '[data-slot="sidebar-tag"] [data-test="sidebar-tag-name"].line-through',
    );

test.describe('сайдбар: подсветка отбора синхронна с фильтром', () => {
    test('«Очистить теги» снимает только теги, остальные фильтры сохраняются', async ({
        page,
    }) => {
        // Гость тоже может отбирать: важен только URL-набор фильтров.
        await page.goto(
            '/posts?tags=definitely_not_a_tag&rating=safe&sort=score&period=week',
        );
        await page.waitForSelector('main', {
            state: 'attached',
            timeout: 120_000,
        });

        await page.locator('[data-test="tags-clear"]').first().click();

        await expect(page).toHaveURL(
            /\/posts\?(?=.*rating=safe)(?=.*sort=score)(?=.*period=week)(?!.*tags=)/,
            { timeout: 60_000 },
        );
    });

    test('снятие чипа применяет отбор сразу, остальные фильтры сохраняются', async ({
        page,
    }) => {
        await page.goto(
            '/posts?tags=definitely_not_a_tag&rating=safe&sort=score&period=week',
        );
        await page.waitForSelector('main', {
            state: 'attached',
            timeout: 120_000,
        });

        await page.locator('[data-test="tag-pill-remove"]').first().click();

        await expect(page).toHaveURL(
            /\/posts\?(?=.*rating=safe)(?=.*sort=score)(?=.*period=week)(?!.*tags=)/,
            { timeout: 60_000 },
        );
        await expect(page.locator('[data-test="tag-pill-remove"]')).toHaveCount(
            0,
        );
    });

    test('Backspace в поле снимает последний чип и применяет отбор', async ({
        page,
    }) => {
        await page.goto('/posts?tags=definitely_not_a_tag another_not_a_tag');
        await page.waitForSelector('main', {
            state: 'attached',
            timeout: 120_000,
        });
        await expect(page.locator('[data-test="tag-pill-remove"]')).toHaveCount(
            2,
        );

        await page.locator('#filter-tags').focus();
        await page.keyboard.press('Backspace');

        await expect(page).toHaveURL(
            /\/posts\?tags=definitely_not_a_tag$|tags=definitely_not_a_tag&/,
            { timeout: 60_000 },
        );
        await expect(page.locator('[data-test="tag-pill-remove"]')).toHaveCount(
            1,
        );
    });

    test('«Очистить теги» и «Сбросить всё» снимают подсветку', async ({
        browser,
        request,
    }) => {
        test.setTimeout(300_000);

        // Нужен тег, который реально есть в сайдбаре страницы: создаём свой пост.
        const tag = uniqueTag('e2e_sb');
        const context = await browser.newContext();
        const page = await context.newPage();

        try {
            await register(page);
            await uploadPost(page, fixture('sample.png'), tag);
            await waitForPost(request, tag);

            // Выбранный тег подсвечен.
            await page.goto(`/posts?tags=${encodeURIComponent(tag)}`);
            await expect(selectedRows(page).first()).toBeVisible({
                timeout: 60_000,
            });

            // «Очистить теги» → URL без тегов, подсветки нет.
            await page.locator('[data-test="tags-clear"]').first().click();
            await expect(page).toHaveURL(/\/posts(\?|$)/, { timeout: 60_000 });
            await expect(selectedRows(page)).toHaveCount(0, {
                timeout: 60_000,
            });
            await expect(excludedRows(page)).toHaveCount(0);

            // Исключённый тег подсвечен (зачёркнут).
            await page.goto(`/posts?tags=-${encodeURIComponent(tag)}`);
            await expect(excludedRows(page).first()).toBeVisible({
                timeout: 60_000,
            });

            // «Сбросить всё» → подсветки нет.
            await page.locator('[data-test="filters-reset"]').click();
            await expect(page).toHaveURL(/\/posts(\?|$)/, { timeout: 60_000 });
            await expect(excludedRows(page)).toHaveCount(0, {
                timeout: 60_000,
            });
            await expect(selectedRows(page)).toHaveCount(0);
        } finally {
            await context.close();
        }
    });
});
