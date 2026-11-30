import { expect, test } from '@playwright/test';

/**
 * Адаптивная вёрстка, приёмка (docs/design/responsive/SPEC.md §4).
 *
 * Проверяем по вьюпортам 375 / 768 / 1024 / 1440 на публичных страницах:
 *   1. нет горизонтального скролла страницы;
 *   2. нет контента, вылезающего за вьюпорт мимо прокручиваемого контейнера
 *      (`overflow-x: auto|scroll` разрешён только для таблиц/блоков по §2.4);
 *   3. изображения и видео не шире своего контейнера.
 *
 * Вне проверки (осознанно): тач-цели ≥44px и «зона нажатия = видимый элемент».
 * Эти критерии зависят от решений по плотности интерфейса (список тегов в
 * сайдбаре, высота `Input`) — их ревизия ждёт решения владельца, чтобы спека
 * не падала на согласованных исключениях (`size="sm"`, inline-ссылки).
 */
const VIEWPORTS = [
    { name: '375', width: 375, height: 812 },
    { name: '768', width: 768, height: 1024 },
    { name: '1024', width: 1024, height: 768 },
    { name: '1440', width: 1440, height: 900 },
] as const;

const PAGES = ['/', '/posts', '/tags', '/pools', '/forum', '/login'] as const;

type Metrics = {
    hScroll: number;
    clipped: { tag: string; cls: string; left: number; right: number }[];
    media: { tag: string; width: number; container: number }[];
};

const measure = (): Metrics => {
    const doc = document.documentElement;
    const vw = window.innerWidth;

    const scrollAncestor = (el: Element): boolean => {
        let parent = el.parentElement;

        while (parent !== null && parent !== doc.body) {
            const overflowX = getComputedStyle(parent).overflowX;

            if (overflowX === 'auto' || overflowX === 'scroll') {
                return true;
            }

            parent = parent.parentElement;
        }

        return false;
    };

    const clipped: Metrics['clipped'] = [];

    for (const el of document.querySelectorAll('body *')) {
        if (typeof el.checkVisibility === 'function' && !el.checkVisibility()) {
            continue;
        }

        const rect = el.getBoundingClientRect();

        if (rect.width === 0 || rect.height === 0) {
            continue;
        }

        const beyond = rect.right > vw + 1 || rect.left < -1;

        if (!beyond || scrollAncestor(el)) {
            continue;
        }

        clipped.push({
            tag: el.tagName.toLowerCase(),
            cls: String(el.className ?? '').slice(0, 100),
            left: Math.round(rect.left),
            right: Math.round(rect.right),
        });
    }

    const media: Metrics['media'] = [];

    for (const el of document.querySelectorAll('img, video')) {
        const rect = el.getBoundingClientRect();
        const container = el.parentElement?.getBoundingClientRect();

        if (rect.width === 0 || container === undefined) {
            continue;
        }

        if (rect.width > container.width + 1) {
            media.push({
                tag: el.tagName.toLowerCase(),
                width: Math.round(rect.width),
                container: Math.round(container.width),
            });
        }
    }

    return {
        hScroll: doc.scrollWidth - vw,
        clipped: clipped.slice(0, 5),
        media,
    };
};

let postPath: string | null = null;

/**
 * Прогрев dev-сервера перед замерами. Первый заход на страницу в dev-контуре
 * (Vite + Windows bind-mount) может занимать десятки секунд: собираются
 * prebundle'ы. Без прогрева тест на 375px падал по таймауту ожидания `<main>`.
 */
test.beforeAll(async ({ browser, request }) => {
    const warmup = await browser.newContext({
        viewport: { width: 375, height: 812 },
        locale: 'ru-RU',
    });
    const page = await warmup.newPage();

    try {
        await page.goto('/login', { waitUntil: 'commit', timeout: 60_000 });
        await page.waitForSelector('main', {
            state: 'attached',
            timeout: 300_000,
        });
    } finally {
        await warmup.close();
    }

    const response = await request.get('/api/v1/posts');
    const payload = (await response.json()) as { data?: { ulid?: string }[] };
    const ulid = payload.data?.[0]?.ulid;

    if (typeof ulid === 'string') {
        postPath = `/posts/${ulid}`;
    }
});

for (const viewport of VIEWPORTS) {
    test(`вёрстка ${viewport.name}px: нет горизонтального скролла и обрезанного контента`, async ({
        browser,
    }) => {
        test.setTimeout(300_000);

        const pages = postPath === null ? [...PAGES] : [...PAGES, postPath];
        const context = await browser.newContext({
            viewport: { width: viewport.width, height: viewport.height },
            locale: 'ru-RU',
        });
        const page = await context.newPage();

        try {
            for (const path of pages) {
                await page.goto(path, {
                    waitUntil: 'commit',
                    timeout: 60_000,
                });

                try {
                    await page.waitForSelector('main', {
                        state: 'attached',
                        timeout: 120_000,
                    });
                } catch {
                    throw new Error(
                        `${path}: <main> не появился за 120 с (${viewport.name}px)`,
                    );
                }

                await page.waitForTimeout(1500);

                const metrics = await page.evaluate(measure);

                expect(
                    metrics.hScroll,
                    `${viewport.name}px ${path}: документ шире вьюпорта на ${metrics.hScroll}px`,
                ).toBeLessThanOrEqual(1);

                expect(
                    metrics.clipped,
                    `${viewport.name}px ${path}: контент вылезает за вьюпорт`,
                ).toEqual([]);

                expect(
                    metrics.media,
                    `${viewport.name}px ${path}: медиа шире контейнера`,
                ).toEqual([]);
            }
        } finally {
            await context.close();
        }
    });
}
