import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import {
    addComment,
    openPost,
    register,
    uniqueTag,
    uploadPost,
    waitForPost,
} from './support/actions';

const fixture = (name: string): string =>
    fileURLToPath(new URL(`./fixtures/${name}`, import.meta.url));

/**
 * Dev-Фаза 11, сценарий 2: real-time — комментарий появляется у второго клиента
 * без перезагрузки (Reverb, публичный канал `post.{ulid}`, ADR-0021).
 */
test('real-time: комментарий виден второму клиенту без перезагрузки', async ({
    browser,
    request,
}) => {
    test.fixme(
        true,
        'Reverb закрывает WS-соединение (клиент с верным ключом/портом получает close, ' +
            'HTTP-handshake отвечает 500 без записей в логах). Подробности — docs/PROGRESS.md, ' +
            'раздел «Dev-Фаза 11». Сценарий готов и включится после починки Reverb.',
    );

    const tag = uniqueTag('e2e_rt');
    const authorContext = await browser.newContext();
    const readerContext = await browser.newContext();
    const author = await authorContext.newPage();
    const reader = await readerContext.newPage();

    try {
        await register(author);
        await uploadPost(author, fixture('sample.png'), tag);
        const post = await waitForPost(request, tag);

        await openPost(author, post.ulid);
        // Второй клиент — гость: публичный канал открыт без авторизации.
        await openPost(reader, post.ulid);

        const body = `Живой комментарий ${Date.now()}`;
        await addComment(author, body);

        // Читатель НЕ перезагружает страницу — комментарий приходит событием.
        await expect(reader.getByText(body)).toBeVisible({ timeout: 30_000 });
    } finally {
        await authorContext.close();
        await readerContext.close();
    }
});
