// Диагностика невидимого шеврона в заголовке группы.
import { chromium } from '@playwright/test';

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto('http://lb.antipin.net/posts', { waitUntil: 'networkidle' });
await page.waitForTimeout(300);

const info = await page.evaluate(() => {
    const trigger = document.querySelector(
        '[data-test="sidebar-tag-group-toggle"]',
    );
    if (!trigger) return { error: 'no trigger' };
    const svg = trigger.querySelector('svg');
    const rect = svg?.getBoundingClientRect();
    const style = svg ? getComputedStyle(svg) : null;

    return {
        triggerRect: trigger.getBoundingClientRect().toJSON(),
        svgHTML: svg?.outerHTML ?? null,
        svgRect: rect?.toJSON() ?? null,
        display: style?.display,
        width: style?.width,
        height: style?.height,
        color: style?.color,
        visibility: style?.visibility,
        opacity: style?.opacity,
    };
});

console.log(JSON.stringify(info, null, 2));
await browser.close();
