// Крупный скриншот блока тегов (для проверки шеврона).
import { chromium } from '@playwright/test';
import { mkdirSync } from 'node:fs';

const OUT = process.env.SHOT_DIR ?? '.';
mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto('http://lb.antipin.net/posts', { waitUntil: 'networkidle' });
await page.waitForTimeout(400);

const block = page.locator('[data-slot="sidebar-tags"]');
await block.screenshot({ path: `${OUT}/groups-zoom.png` });

const chevrons = await page
    .locator('[data-test="sidebar-tag-group-toggle"] svg')
    .count();
const html = await page
    .locator('[data-test="sidebar-tag-group-toggle"]')
    .first()
    .evaluate((el) => el.outerHTML.slice(0, 600));
console.log('chevrons:', chevrons);
console.log('first trigger HTML:', html);

await browser.close();
