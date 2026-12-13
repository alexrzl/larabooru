import {
    expect,
    type APIRequestContext,
    type Locator,
    type Page,
} from '@playwright/test';
import { randomBytes } from 'node:crypto';
import { appendFileSync, copyFileSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { extname, join } from 'node:path';

/**
 * Хелперы E2E (Dev-Фаза 11): регистрация, вход, загрузка, ожидание обработки.
 *
 * Стенд — dev-контур (`:8000`), пользователи создаются с уникальными e-mail и
 * handle, теги постов — с уникальным суффиксом, чтобы прогоны были идемпотентны
 * и не цеплялись за данные друг друга.
 */
export const PASSWORD = 'secret-password-1';

export function stamp(): string {
    return `${Date.now()}${Math.floor(Math.random() * 1000)}`;
}

export interface TestUser {
    name: string;
    handle: string;
    email: string;
}

export function uniqueUser(prefix = 'e2e'): TestUser {
    const id = stamp();

    return {
        name: `E2E ${id}`,
        handle: `${prefix}${id}`.slice(0, 32),
        email: `${prefix}${id}@example.com`,
    };
}

export function uniqueTag(prefix = 'e2e'): string {
    return `${prefix}_${stamp()}`;
}

/**
 * Клик с повтором до выполнения условия. Svelte гидратирует страницу уже после
 * `domcontentloaded`: первый клик может попасть в «мёртвую» кнопку, и POST
 * вообще не уйдёт. Поэтому кликаем, ждём результат и при неудаче повторяем.
 */
async function clickUntil(
    button: Locator,
    done: () => Promise<void>,
): Promise<void> {
    for (let attempt = 0; attempt < 3; attempt++) {
        // Кнопка может быть disabled: запрос уже ушёл (processing) и просто долго
        // идёт на медленном стенде — тогда не кликаем повторно, а ждём результат.
        if (await button.isEnabled().catch(() => false)) {
            await button.click({ timeout: 15_000 }).catch(() => {});
        }

        try {
            await done();

            return;
        } catch {
            await page_wait(button);
        }
    }

    await done();
}

async function page_wait(locator: Locator): Promise<void> {
    await locator.page().waitForTimeout(3_000);
}

export async function login(
    page: Page,
    email: string,
    password = PASSWORD,
): Promise<void> {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.fill('#email', email);
    await page.fill('#password', password);

    // Вход ведёт на главную (`config/fortify.php` → home = '/'), Dashboard
    // доступен только стаффу (2026-11-28), поэтому ждём корень.
    await clickUntil(page.locator('[data-test="login-button"]'), () =>
        expect(page).toHaveURL(/^https?:\/\/[^/]+\/$/, { timeout: 20_000 }),
    );
}

export async function register(
    page: Page,
    user: TestUser = uniqueUser(),
): Promise<TestUser> {
    await page.goto('/register', { waitUntil: 'domcontentloaded' });
    await page.fill('#name', user.name);
    await page.fill('#email', user.email);
    await page.fill('#handle', user.handle);
    await page.fill('#password', PASSWORD);
    await page.fill('#password_confirmation', PASSWORD);

    // Н4 пост-ревью: новому аккаунту выдаётся роль `user` — доступен dashboard,
    // а не редирект на верификацию email (ADR-0013: локально верификация off).
    // Регистрация тоже ведёт на главную: Dashboard теперь только для стаффа.
    await clickUntil(page.locator('[data-test="register-user-button"]'), () =>
        expect(page).toHaveURL(/^https?:\/\/[^/]+\/$/, { timeout: 20_000 }),
    );

    return user;
}

/**
 * Уникальная копия фикстуры: сервер отвергает повторную загрузку того же файла
 * как дубликат по MD5 (`common.upload_duplicate`), поэтому к байтам добавляется
 * случайный «хвост». PNG и MP4 после IEND/moov такой хвост переживают
 * (проверено `identify` и `ffprobe`).
 */
function uniqueCopy(filePath: string): { path: string; dir: string } {
    const dir = mkdtempSync(join(tmpdir(), 'larabooru-e2e-'));
    const target = join(
        dir,
        `upload-${randomBytes(6).toString('hex')}${extname(filePath)}`,
    );

    copyFileSync(filePath, target);
    appendFileSync(target, randomBytes(32));

    return { path: target, dir };
}

export async function uploadPost(
    page: Page,
    filePath: string,
    tag: string,
): Promise<void> {
    const upload = uniqueCopy(filePath);

    try {
        await page.goto('/posts?modal=create', {
            waitUntil: 'domcontentloaded',
        });
        await page.locator('input[type=file]').setInputFiles(upload.path);

        // TagInput коммитит тег по Enter (не по вводу): без этого пост уйдёт без тегов.
        const tags = page.locator('#post-tags');
        await tags.fill(tag);
        await tags.press('Enter');

        // После загрузки контроллер уводит на `home` — ждём уход со страницы загрузки.
        await clickUntil(
            page
                .getByRole('dialog')
                .getByRole('button', { name: /Загрузить пост/ }),
            () =>
                expect(page).not.toHaveURL(/\?modal=create/, {
                    timeout: 25_000,
                }),
        );
    } finally {
        rmSync(upload.dir, { recursive: true, force: true });
    }
}

export interface PostPayload {
    ulid: string;
    preview_url: string | null;
    tags: string[];
    score: number;
}

/**
 * Ждёт, пока пост с тегом станет публично видимым (обработка медиа идёт в
 * очереди, а `pending`-пост гостю не отдаётся — это и есть готовность).
 */
export async function waitForPost(
    api: APIRequestContext,
    tag: string,
    timeoutMs = 90_000,
): Promise<PostPayload> {
    const started = Date.now();

    while (Date.now() - started < timeoutMs) {
        const response = await api.get('/api/v1/posts', {
            params: { tags: tag, per_page: 5 },
        });

        if (response.ok()) {
            const body = (await response.json()) as { data?: PostPayload[] };
            // Превью появляется чуть позже статуса `active`: конверсии Media Library
            // выполняются отдельной задачей, поэтому ждём и его.
            const post = (body.data ?? []).find(
                (candidate) =>
                    candidate.tags?.includes(tag) &&
                    candidate.preview_url !== null,
            );

            if (post) {
                return post;
            }
        }

        await new Promise((resolve) => setTimeout(resolve, 1_500));
    }

    throw new Error(
        `Пост с тегом «${tag}» не стал видимым за ${timeoutMs} мс`,
    );
}

export async function openPost(page: Page, ulid: string): Promise<void> {
    await page.goto(`/posts/${ulid}`, { waitUntil: 'domcontentloaded' });
    await expect(page.locator('[data-page="posts-show"]')).toBeVisible();
}

/**
 * Ждёт, пока detail-эндпоинт поста удовлетворит условию (например, появятся
 * кадры анимации: они генерируются отдельной задачей после превью).
 */
export async function waitForDetail<T>(
    api: APIRequestContext,
    ulid: string,
    predicate: (data: T) => boolean,
    timeoutMs = 120_000,
): Promise<T> {
    const started = Date.now();
    let last: T | null = null;

    while (Date.now() - started < timeoutMs) {
        const response = await api.get(`/api/v1/posts/${ulid}`);

        if (response.ok()) {
            const body = (await response.json()) as { data?: T };
            last = body.data ?? null;

            if (last !== null && predicate(last)) {
                return last;
            }
        }

        await new Promise((resolve) => setTimeout(resolve, 1_500));
    }

    throw new Error(
        `detail поста ${ulid} не удовлетворил условию за ${timeoutMs} мс`,
    );
}

export async function voteUp(page: Page): Promise<void> {
    const up = page.locator('[data-slot="vote-widget"] button').first();
    await expect(up).toBeVisible();

    await clickUntil(up, () =>
        expect(up).toHaveAttribute('aria-pressed', 'true', { timeout: 20_000 }),
    );
}

export async function addComment(page: Page, body: string): Promise<void> {
    const form = page.locator('[data-slot="comment-form"]');
    const textarea = form.locator('textarea');

    await textarea.fill(body);

    // Успех = форма сбросилась (`onSuccess: form.reset('body')`), а не «текст виден»:
    // в UI комментарий приходит broadcast'ом, если WS доступен.
    await clickUntil(form.locator('button[type=submit]'), () =>
        expect(textarea).toHaveValue('', { timeout: 25_000 }),
    );

    // В сценарии «загрузка → голос → комментарий» проверяем сохранение, поэтому
    // при отсутствии broadcast'а перезагружаем страницу (realtime — отдельный
    // сценарий tests/e2e/realtime.spec.ts).
    if (
        !(await page
            .getByText(body)
            .isVisible()
            .catch(() => false))
    ) {
        await page.reload({ waitUntil: 'domcontentloaded' });
    }

    await expect(page.getByText(body).first()).toBeVisible({ timeout: 30_000 });
}
