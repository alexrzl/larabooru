// Крупный фрагмент сайдбара: заголовки групп и шевроны.
import { chromium } from '@playwright/test';

const OUT = 'C:/Users/Orphen/AppData/Local/Temp/larabooru-shots';
const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 3,
});
const page = await context.newPage();
await page.goto('http://lb.antipin.net/posts', { waitUntil: 'networkidle' });
await page.waitForTimeout(400);

await page.screenshot({
    path: `${OUT}/sidebar-top-zoom.png`,
    clip: { x: 0, y: 80, width: 250, height: 330 },
});

console.log('ok');
await browser.close();
