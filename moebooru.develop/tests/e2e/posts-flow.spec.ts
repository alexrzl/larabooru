import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import {
    addComment,
    login,
    openPost,
    register,
    uniqueTag,
    uploadPost,
    voteUp,
    waitForPost,
} from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Dev-Фаза 11, сценарий 1: регистрация → загрузка → голос → комментарий.
 *
 * Голосует второй пользователь: за свой пост сервер отвечает 422
 * (`VotePostAction`), поэтому автор загружает и комментирует, а голосует гость
 * из второго контекста (`raziel@example.com` из dev-сидов).
 */
test('регистрация → загрузка → голос → комментарий', async ({
    browser,
    request,
}) => {
    const tag = uniqueTag('e2e_flow');
    const authorContext = await browser.newContext();
    const voterContext = await browser.newContext();
    const author = await authorContext.newPage();
    const voter = await voterContext.newPage();

    try {
        await register(author);
        await uploadPost(author, fixture('sample.png'), tag);

        const post = await waitForPost(request, tag);
        expect(
            post.preview_url,
            'превью должно появиться после обработки',
        ).toBeTruthy();

        // Голос — от другого пользователя.
        await login(voter, 'raziel@example.com', 'password');
        await openPost(voter, post.ulid);
        await voteUp(voter);

        // Комментарий — от автора (свой пост комментировать можно).
        await openPost(author, post.ulid);
        await addComment(author, 'Первый E2E-комментарий');

        // Голос сохранён: detail-эндпоинт отдаёт атрибуты без JSON:API-обёртки.
        const detail = await request.get(`/api/v1/posts/${post.ulid}`);
        expect(detail.ok()).toBeTruthy();
        const body = (await detail.json()) as { data?: { score?: number } };
        expect(body.data?.score ?? 0).toBeGreaterThanOrEqual(1);
    } finally {
        await authorContext.close();
        await voterContext.close();
    }
});
