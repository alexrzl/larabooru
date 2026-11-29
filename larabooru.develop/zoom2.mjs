import { chromium } from '@playwright/test';
const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 480, height: 900 },
    deviceScaleFactor: 3,
});
const page = await context.newPage();
await page.goto('http://lb.antipin.net/posts', { waitUntil: 'networkidle' });
await page.waitForTimeout(400);
const t = page.locator('[data-test="sidebar-tag-group-toggle"]');
for (let i = 0; i < (await t.count()); i++)
    await t.nth(i).screenshot({
        path: `C:/Users/Orphen/AppData/Local/Temp/larabooru-shots/trigger-${i}.png`,
    });
await browser.close();
console.log('ok');
