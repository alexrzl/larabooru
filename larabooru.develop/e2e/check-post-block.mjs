import { chromium } from '@playwright/test';

const BASE = 'http://195.208.94.21';
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });

await page.goto(`${BASE}/login`, { waitUntil: 'networkidle' });
await page.fill('input[type="email"]', 'admin@larabooru.local');
await page.fill('input[type="password"]', '1ece9cb7ec99105ff5e8!');
await page.click('button[type="submit"]');
await page.waitForURL((url) => !url.pathname.startsWith('/login'), {
    timeout: 20000,
});

await page.goto(`${BASE}/posts?tags=1girl`, { waitUntil: 'networkidle' });
const firstHref = await page
    .locator('a[href^="/posts/"]')
    .first()
    .getAttribute('href');
console.log('ссылка карточки:', firstHref);

await page.locator('a[href^="/posts/"]').first().click();
await page.waitForTimeout(1200);
console.log('URL поста:', page.url());

const label = await page
    .locator('[data-slot="post-neighbors"]')
    .innerText()
    .catch(() => '(нет полосы)');
console.log('полоса переходов:', label.replace(/\s+/g, ' ').trim());

const info = await page
    .locator('[data-slot="post-info"]')
    .innerText()
    .catch(() => '(нет блока)');
console.log('блок информации:', info.replace(/\s+/g, ' ').slice(0, 220));

await browser.close();
