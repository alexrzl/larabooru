#!/usr/bin/env node
//
// Ручной a11y-прогон против живого стенда (волна 19).
//
// Не e2e-тест и не часть CI: диагностический скрипт для проверки «вживую» —
// skip-link, порядок Tab, ловушки фокуса (модалка, мобильная панель),
// ARIA-автокомплит, фокус на поле после ошибки и axe-core по ключевым страницам.
//
// Требования: `npm i --no-save axe-core` (axe не в зависимостях), браузеры
// Playwright (`npx playwright install chromium`).
//
// Запуск:
//   A11Y_BASE_URL=http://lb.antipin.net \
//   A11Y_USER='tester@larabooru.local' \
//   A11Y_PASSWORD='…' \
//   node scripts/a11y-live-check.mjs
//
// Код возврата: 0 — все проверки прошли, 1 — есть FAIL, 2 — нет окружения.

import { createRequire } from 'node:module';
import { chromium } from 'playwright';

const BASE = (process.env.A11Y_BASE_URL ?? '').replace(/\/+$/, '');
const USER = process.env.A11Y_USER ?? '';
const PASSWORD = process.env.A11Y_PASSWORD ?? '';
// Одноразовый e-mail для сценария ошибки: 5 попыток/минуту на email+IP
// (Fortify), иначе повторные прогоны ловят 429 вместо ошибки валидации.
const ERROR_EMAIL = `a11y-retry-${Date.now()}@example.test`;

if (!BASE || !USER || !PASSWORD) {
    console.error('Нужны A11Y_BASE_URL, A11Y_USER и A11Y_PASSWORD');
    process.exit(2);
}

const require = createRequire(import.meta.url);

let axePath = null;

try {
    axePath = require.resolve('axe-core/axe.min.js');
} catch {
    console.warn(
        'axe-core не установлен — axe-проверки пропущены (npm i --no-save axe-core)',
    );
}

const results = [];

function expect(condition, message) {
    if (!condition) {
        throw new Error(message);
    }
}

async function check(name, fn) {
    try {
        const detail = await fn();

        results.push({ ok: true, name, detail: detail ?? '' });
        console.log(`PASS  ${name}${detail ? ` — ${detail}` : ''}`);
    } catch (error) {
        results.push({ ok: false, name, detail: error.message });
        console.log(`FAIL  ${name} — ${error.message}`);
    }
}

async function focused(page) {
    return page.evaluate(() => {
        const el = document.activeElement;

        return {
            tag: el?.tagName ?? null,
            id: el?.id ?? null,
            name: el?.getAttribute?.('name') ?? null,
            role: el?.getAttribute?.('role') ?? null,
            href: el?.getAttribute?.('href') ?? null,
            text: (el?.textContent ?? '').trim().slice(0, 60),
            inDialog: el !== null && el.closest?.('[role="dialog"]') !== null,
        };
    });
}

async function login(page) {
    await page.goto(`${BASE}/login`);
    await page.fill('input[type="email"]', USER);
    await page.fill('input[type="password"]', PASSWORD);
    await page.click('button[type="submit"]');
    await page.waitForLoadState('networkidle');
    expect(!page.url().endsWith('/login'), `вход не удался: ${page.url()}`);
}

/**
 * Ждём, пока FocusFirstError поставит фокус: эффект срабатывает после
 * применения props и двух кадров, фиксированный таймаут — источник флаки.
 */
async function waitForEmailFocus(page, timeout = 8000) {
    await page.waitForFunction(
        () => {
            const el = document.activeElement;

            return (
                el !== null &&
                (el.getAttribute?.('name') === 'email' || el.id === 'email')
            );
        },
        null,
        { timeout },
    );
}

const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 1280, height: 900 },
    bypassCSP: true,
});

const page = await context.newPage();

try {
    // 1. Skip-link гостем: первый Tab — ссылка «Перейти к содержимому».
    await check('skip-link первым Tab и переход к main', async () => {
        await page.goto(`${BASE}/`);
        // Ждём гидрацию Svelte: до неё Tab/Enter уходят в пустой документ.
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(300);
        await page.keyboard.press('Tab');

        const first = await focused(page);

        expect(
            first.href === '#main',
            `первый фокус: ${JSON.stringify(first)}`,
        );

        await page.keyboard.press('Enter');
        await page.waitForTimeout(300);

        const state = await page.evaluate(() => ({
            hash: location.hash,
            activeId: document.activeElement?.id ?? null,
            mainInView: (() => {
                const main = document.getElementById('main');

                if (!main) {
                    return false;
                }

                const rect = main.getBoundingClientRect();

                return rect.top < window.innerHeight && rect.bottom > 0;
            })(),
        }));

        expect(state.hash === '#main', `hash=${state.hash}`);
        expect(
            state.activeId === 'main' || state.mainInView,
            `после Enter фокус=${state.activeId}, main не в виду`,
        );

        return `фокус → ${state.activeId ?? 'main'}`;
    });

    // 2. Ошибка формы: фокус на поле, aria-invalid и aria-describedby с текстом.
    await check(
        'ошибка формы: фокус, aria-invalid, aria-describedby',
        async () => {
            const errorPage = await context.newPage();

            try {
                await errorPage.goto(`${BASE}/login`);
                await errorPage.fill('input[type="email"]', ERROR_EMAIL);
                await errorPage.fill(
                    'input[type="password"]',
                    'definitely-wrong-password',
                );
                await errorPage.click('button[type="submit"]');
                await errorPage.waitForLoadState('networkidle');
                await waitForEmailFocus(errorPage);

                const active = await focused(errorPage);

                expect(
                    active.name === 'email' || active.id === 'email',
                    `фокус: ${JSON.stringify(active)}`,
                );

                const relation = await errorPage.evaluate(() => {
                    const el = document.activeElement;
                    const id = el?.getAttribute?.('aria-describedby') ?? '';
                    const described = id ? document.getElementById(id) : null;

                    return {
                        invalid: el?.getAttribute?.('aria-invalid') ?? null,
                        describedBy: id,
                        describedText: (described?.textContent ?? '').trim(),
                    };
                });

                expect(
                    relation.invalid === 'true',
                    `aria-invalid=${relation.invalid}`,
                );
                expect(
                    relation.describedBy !== '' &&
                        relation.describedText !== '',
                    `aria-describedby=${relation.describedBy}, текст=${relation.describedText}`,
                );

                // Повторная попытка с той же ошибкой должна снова ставить фокус
                // (дедупликация по объекту errors, а не по набору имён).
                // Пароль после redirect back очищается — заполняем снова.
                await errorPage.fill(
                    'input[type="password"]',
                    'definitely-wrong-password',
                );
                await errorPage.click('button[type="submit"]');
                await errorPage.waitForLoadState('networkidle');
                await waitForEmailFocus(errorPage);

                const retry = await focused(errorPage);

                expect(
                    retry.name === 'email' || retry.id === 'email',
                    `повторная ошибка: фокус ${JSON.stringify(retry)}`,
                );

                return `фокус=${active.name ?? active.id}, описание=«${relation.describedText.slice(0, 30)}…», повтор — снова фокус`;
            } finally {
                await errorPage.close();
            }
        },
    );

    await login(page);

    // 3. Страница поста: один h1, landmark main, у картинок есть alt.
    await check('пост: h1, main, alt у картинок', async () => {
        await page.goto(`${BASE}/posts/1`);
        await page.waitForLoadState('networkidle');

        const info = await page.evaluate(() => ({
            h1: document.querySelectorAll('h1').length,
            main: Boolean(document.querySelector('main#main')),
            images: [...document.images].map((image) => ({
                hasAlt: image.hasAttribute('alt'),
                alt: image.getAttribute('alt') ?? '',
                src: image.currentSrc.split('/').pop() ?? '',
            })),
        }));

        expect(info.h1 === 1, `h1: ${info.h1}`);
        expect(info.main, 'нет main#main');

        const missingAlt = info.images.filter((image) => !image.hasAlt);

        expect(
            missingAlt.length === 0,
            `без alt: ${missingAlt.map((image) => image.src).join(', ')}`,
        );

        return `h1=1, картинок с alt: ${info.images.length}`;
    });

    // 4. Модалка загрузки: фокус внутри, Tab не выходит, Escape закрывает.
    await check('модалка: фокус-ловушка и Escape', async () => {
        await page.goto(`${BASE}/posts`);
        await page.waitForLoadState('networkidle');

        const trigger = page
            .getByRole('button', { name: /Загрузить пост|Upload post/ })
            .first();

        await trigger.click();

        const dialog = page.locator('[role="dialog"]').first();

        await dialog.waitFor({ state: 'visible', timeout: 5000 });
        await page.waitForTimeout(250);

        let active = await focused(page);

        expect(
            active.inDialog,
            `фокус не в диалоге: ${JSON.stringify(active)}`,
        );

        for (let i = 0; i < 14; i++) {
            await page.keyboard.press('Tab');
            active = await focused(page);

            expect(
                active.inDialog,
                `Tab ${i + 1} вышел из диалога: ${JSON.stringify(active)}`,
            );
        }

        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden', timeout: 5000 });

        const after = await focused(page);

        expect(
            after.text.includes('Загрузить пост') ||
                after.text.includes('Upload post'),
            `фокус не вернулся на кнопку: ${JSON.stringify(after)}`,
        );

        return 'ловушка держит, Escape вернул фокус';
    });

    // 5. Мобильная панель: тот же контракт диалога.
    await check('мобильная панель: ловушка фокуса и Escape', async () => {
        const mobile = await browser.newContext({
            viewport: { width: 390, height: 844 },
        });
        const mobilePage = await mobile.newPage();

        try {
            await login(mobilePage);
            await mobilePage.waitForLoadState('networkidle');

            const trigger = mobilePage
                .locator('[data-slot="sidebar-trigger"]')
                .first();

            await trigger.click();

            const dialog = mobilePage.locator('[role="dialog"]').first();

            await dialog.waitFor({ state: 'visible', timeout: 5000 });
            await mobilePage.waitForTimeout(250);

            let active = await focused(mobilePage);

            expect(
                active.inDialog,
                `фокус не в панели: ${JSON.stringify(active)}`,
            );

            for (let i = 0; i < 10; i++) {
                await mobilePage.keyboard.press('Tab');
                active = await focused(mobilePage);

                expect(
                    active.inDialog,
                    `Tab ${i + 1} вышел из панели: ${JSON.stringify(active)}`,
                );
            }

            await mobilePage.keyboard.press('Escape');
            await dialog.waitFor({ state: 'hidden', timeout: 5000 });

            const after = await focused(mobilePage);

            expect(
                after.role === 'button' || after.text.includes('панель'),
                `фокус не вернулся на trigger: ${JSON.stringify(after)}`,
            );

            return 'ловушка держит, Escape вернул фокус';
        } finally {
            await mobile.close();
        }
    });

    // 6. Автокомплит тегов: combobox/listbox/activedescendant.
    await check('автокомплит тегов: combobox и activedescendant', async () => {
        await page.goto(`${BASE}/posts`);
        await page.waitForLoadState('networkidle');

        const combobox = page.locator('[role="combobox"]').first();

        await combobox.click();
        await combobox.fill('1');
        await page.waitForTimeout(400);

        const expanded = await combobox.getAttribute('aria-expanded');

        expect(expanded === 'true', `aria-expanded=${expanded}`);

        await page.keyboard.press('ArrowDown');
        await page.waitForTimeout(150);

        const activeId = await combobox.getAttribute('aria-activedescendant');

        expect(Boolean(activeId), 'нет aria-activedescendant');

        const option = page.locator(`#${activeId}`);

        expect((await option.count()) === 1, `option #${activeId} не найдена`);

        const selected = await option.getAttribute('aria-selected');

        expect(selected === 'true', `aria-selected=${selected}`);

        expect(
            (await page.locator('[role="listbox"]').count()) >= 1,
            'нет listbox',
        );

        return `activedescendant=${activeId}`;
    });

    // 7. axe-core по ключевым страницам.
    if (axePath) {
        const pages = ['/', '/posts', '/posts/1', '/notifications', '/profile'];

        for (const path of pages) {
            await check(`axe ${path}`, async () => {
                await page.goto(`${BASE}${path}`);
                await page.waitForLoadState('networkidle');
                await page.addScriptTag({ path: axePath });

                const report = await page.evaluate(
                    async () =>
                        // eslint-disable-next-line no-undef
                        await window.axe.run(document, {
                            runOnly: {
                                type: 'tag',
                                values: [
                                    'wcag2a',
                                    'wcag2aa',
                                    'wcag21a',
                                    'wcag21aa',
                                ],
                            },
                        }),
                );

                const serious = report.violations.filter(
                    (violation) =>
                        violation.impact === 'critical' ||
                        violation.impact === 'serious',
                );

                const summary = report.violations
                    .map(
                        (violation) =>
                            `${violation.impact}:${violation.id}×${violation.nodes.length}`,
                    )
                    .join(' ');

                expect(
                    serious.length === 0,
                    `critical/serious: ${serious.map((v) => `${v.id} (${v.nodes.length})`).join(', ')}`,
                );

                return summary === ''
                    ? 'нарушений нет'
                    : `нарушения: ${summary}`;
            });
        }
    }
} finally {
    await browser.close();
}

const failed = results.filter((result) => !result.ok);
const passed = results.length - failed.length;

console.log(`\nИтого: ${passed} OK, ${failed.length} FAIL`);

if (failed.length > 0) {
    process.exit(1);
}
