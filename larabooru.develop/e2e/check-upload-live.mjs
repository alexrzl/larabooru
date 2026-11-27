import { chromium } from '@playwright/test';

const BASE = 'http://lb.antipin.net';
const PNG =
    'D:/Work folder/Orphen/AI Projects/larabooru/larabooru.develop/tests/e2e/fixtures/sample.png';

const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });

await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
await page.fill('input[type="email"]', 'admin@larabooru.local');
await page.fill('input[type="password"]', '1ece9cb7ec99105ff5e8!');
await page.click('button[type="submit"]');
await page.waitForURL((url) => !url.pathname.startsWith('/login'), {
    timeout: 20000,
});

await page.goto(`${BASE}/posts?modal=create`, { waitUntil: 'networkidle' });
await page.waitForTimeout(800);

await page.locator('input[type="file"]').setInputFiles(PNG);
await page.waitForTimeout(500);

// отправляем форму загрузки
const submit = page
    .locator('form')
    .filter({ has: page.locator('input[type="file"]') })
    .locator('button[type="submit"]')
    .first();
await submit.click();

await page.waitForURL(/\/posts\/\d+/, { timeout: 30000 });
console.log('после загрузки:', page.url());

// ждём, пока фоновая обработка завершится и появятся файлы — без перезагрузки страницы
const img = page.locator('[data-slot="post-image"]');
let appeared = false;
for (let i = 0; i < 30; i++) {
    await page.waitForTimeout(1000);
    if ((await img.count()) > 0) {
        const ok = await img.evaluate(
            (el) => el instanceof HTMLImageElement && el.naturalWidth > 0,
        );
        if (ok) {
            appeared = true;
            break;
        }
    }
}
console.log('картинка появилась без F5:', appeared);
console.log(
    'баннер обработки остался:',
    await page.locator('[data-slot="post-processing"]').count(),
);

await page.screenshot({
    path: 'e2e/upload-live.png',
    clip: { x: 260, y: 0, width: 900, height: 420 },
});
await browser.close();
