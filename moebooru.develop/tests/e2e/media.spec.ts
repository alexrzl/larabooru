import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import {
    openPost,
    register,
    uniqueTag,
    uploadPost,
    waitForDetail,
    waitForPost,
} from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

interface PostDetail {
    frames_count?: number;
    files?: {
        frames?: string[];
        preview?: string | null;
        sample?: string | null;
    };
}

/**
 * Dev-Фаза 11, сценарии 6–7: медиа — GIF (кадры) и видео (постер/воспроизведение).
 * Кадры и конверсии появляются отдельными задачами, поэтому ждём detail-ответ.
 */
test('GIF: загрузка → кадры извлекаются', async ({ page, request }) => {
    const tag = uniqueTag('e2e_gif');

    await register(page);
    await uploadPost(page, fixture('animated.gif'), tag);

    const post = await waitForPost(request, tag, 120_000);
    const detail = await waitForDetail<PostDetail>(
        request,
        post.ulid,
        (data) => (data.files?.frames?.length ?? 0) >= 2,
        120_000,
    );

    expect(detail.frames_count ?? 0).toBeGreaterThanOrEqual(2);
    expect(detail.files?.frames?.length ?? 0).toBeGreaterThanOrEqual(2);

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
    const detail = await waitForDetail<PostDetail>(
        request,
        post.ulid,
        (data) => Boolean(data.files?.preview) && Boolean(data.files?.sample),
        180_000,
    );

    await openPost(page, post.ulid);

    // Постер отдаётся через `/media/previews/...` и тот же адрес стоит на `<video>`.
    const poster = detail.files?.preview ?? '';
    expect(poster).toContain('/media/previews/');

    const video = page.locator('video');
    await expect(video).toBeVisible();
    await expect(video).toHaveAttribute('poster', poster);
});
