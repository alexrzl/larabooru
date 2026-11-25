import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import {
    openPost,
    register,
    uniqueTag,
    uploadPost,
    waitForPost,
} from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Dev-Фаза 11, сценарии 6–7: медиа — GIF (кадры) и видео (постер/воспроизведение).
 * Обработка идёт в очереди (Horizon), поэтому пост ждём до появления превью.
 */
test('GIF: загрузка → кадры извлекаются', async ({ page, request }) => {
    const tag = uniqueTag('e2e_gif');

    await register(page);
    await uploadPost(page, fixture('animated.gif'), tag);

    const post = await waitForPost(request, tag, 120_000);
    const detail = await request.get(`/api/v1/posts/${post.ulid}`);
    expect(detail.ok()).toBeTruthy();

    const body = (await detail.json()) as {
        data?: { attributes?: { files?: { frames?: string[] } } };
    };
    const frames = body.data?.attributes?.files?.frames ?? [];

    expect(
        frames.length,
        'у анимированного GIF должны быть кадры',
    ).toBeGreaterThanOrEqual(2);

    await openPost(page, post.ulid);
    await expect(page.locator('img').first()).toBeVisible();
});

test('видео: загрузка → постер и воспроизведение', async ({
    page,
    request,
}) => {
    const tag = uniqueTag('e2e_video');

    await register(page);
    await uploadPost(page, fixture('clip.mp4'), tag);

    const post = await waitForPost(request, tag, 180_000);

    await openPost(page, post.ulid);
    const video = page.locator('video');
    await expect(video).toBeVisible();
    await expect(video).toHaveAttribute('poster', /\/media\//);

    // Браузер должен суметь начать воспроизведение (WebM/MP4 в Chromium).
    const readyState = await video.evaluate(
        async (element: HTMLVideoElement) => {
            element.muted = true;

            try {
                await element.play();

                return element.readyState;
            } catch {
                return -1;
            }
        },
    );

    expect(readyState).toBeGreaterThan(0);
});
