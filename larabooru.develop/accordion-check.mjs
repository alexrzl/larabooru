// Проверка аккордеона групп тегов + скриншоты (не коммитится).
import { chromium } from '@playwright/test';
import { mkdirSync } from 'node:fs';

const BASE = 'http://lb.antipin.net';
const OUT = process.env.SHOT_DIR ?? '.';
mkdirSync(OUT, { recursive: true });

const results = [];
const check = (name, ok, extra = '') => {
    results.push(ok);
    console.log(`${ok ? 'OK  ' : 'FAIL'} ${name}${extra ? ' — ' + extra : ''}`);
};

const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
});
const page = await context.newPage();
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('pageerror', (e) => errors.push(e.message));

const toggles = page.locator('[data-test="sidebar-tag-group-toggle"]');

// 1. По умолчанию всё открыто
await page.goto(`${BASE}/posts`, { waitUntil: 'networkidle' });
const groupCount = await toggles.count();
const expandedCount = await page
    .locator('[data-test="sidebar-tag-group-toggle"][aria-expanded="true"]')
    .count();
check('группы отрисованы', groupCount >= 2, String(groupCount));
check(
    'по умолчанию все открыты',
    expandedCount === groupCount,
    `${expandedCount}/${groupCount}`,
);
await page.screenshot({ path: `${OUT}/groups-expanded.png` });

// 2. Сворачиваем первую группу
const first = toggles.first();
const firstName = ((await first.textContent()) ?? '').trim();
await first.click();
await page.waitForTimeout(400);
const collapsed = await page
    .locator('[data-test="sidebar-tag-group-toggle"][aria-expanded="false"]')
    .count();
check('группа сворачивается', collapsed === 1, `${firstName} -> collapsed`);
await page.screenshot({ path: `${OUT}/groups-collapsed.png` });

// 3. Перезагрузка: состояние запомнилось
await page.reload({ waitUntil: 'networkidle' });
const stillCollapsed = await page
    .locator('[data-test="sidebar-tag-group-toggle"][aria-expanded="false"]')
    .count();
check('состояние запомнилось после reload', stillCollapsed === 1);

// 4. Авто-раскрытие: отбор тега из свёрнутой группы
const closedName = (
    (await page
        .locator(
            '[data-test="sidebar-tag-group-toggle"][aria-expanded="false"]',
        )
        .first()
        .textContent()) ?? ''
).trim();
await page.goto(`${BASE}/posts?tags=original`, { waitUntil: 'networkidle' });
await page.waitForTimeout(500);
const badge = page.locator('[data-test="sidebar-tag-group-selected"]');
const badgeText = (
    (await badge
        .first()
        .textContent()
        .catch(() => '')) ?? ''
).trim();
const expandedNow = await page
    .locator('[data-test="sidebar-tag-group-toggle"][aria-expanded="true"]')
    .count();
check(
    'группа с выбранным тегом раскрылась',
    expandedNow === groupCount,
    `${expandedNow}/${groupCount} (была свёрнута: ${closedName})`,
);
check('бейдж выбранных показан', badgeText === '1', badgeText);
await page.screenshot({ path: `${OUT}/groups-selected-badge.png` });

// 5. Мобильная шторка: то же поведение
await page.setViewportSize({ width: 390, height: 844 });
await page.goto(`${BASE}/posts`, { waitUntil: 'networkidle' });
await page.locator('[data-sidebar="trigger"]').first().click();
await page.waitForTimeout(600);
const mobileToggle = page
    .locator('[data-test="sidebar-tag-group-toggle"]')
    .first();
const before = await mobileToggle.getAttribute('aria-expanded');
await mobileToggle.click();
await page.waitForTimeout(400);
const after = await mobileToggle.getAttribute('aria-expanded');
check(
    'в мобильной шторке группа переключается',
    before !== after,
    `${before} -> ${after}`,
);

check(
    'консоль без ошибок',
    errors.length === 0,
    errors.slice(0, 3).join(' | '),
);

await browser.close();
const failed = results.filter((ok) => !ok).length;
console.log(`\nИтого: ${results.length - failed}/${results.length} ok`);
if (failed > 0) process.exitCode = 1;
