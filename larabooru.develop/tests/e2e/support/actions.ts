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
 * РҐРµР»РїРµСЂС‹ E2E (Dev-Р¤Р°Р·Р° 11): СЂРµРіРёСЃС‚СЂР°С†РёСЏ, РІС…РѕРґ, Р·Р°РіСЂСѓР·РєР°, РѕР¶РёРґР°РЅРёРµ РѕР±СЂР°Р±РѕС‚РєРё.
 *
 * РЎС‚РµРЅРґ вЂ” dev-РєРѕРЅС‚СѓСЂ (`:8000`), РїРѕР»СЊР·РѕРІР°С‚РµР»Рё СЃРѕР·РґР°СЋС‚СЃСЏ СЃ СѓРЅРёРєР°Р»СЊРЅС‹РјРё e-mail Рё
 * handle, С‚РµРіРё РїРѕСЃС‚РѕРІ вЂ” СЃ СѓРЅРёРєР°Р»СЊРЅС‹Рј СЃСѓС„С„РёРєСЃРѕРј, С‡С‚РѕР±С‹ РїСЂРѕРіРѕРЅС‹ Р±С‹Р»Рё РёРґРµРјРїРѕС‚РµРЅС‚РЅС‹
 * Рё РЅРµ С†РµРїР»СЏР»РёСЃСЊ Р·Р° РґР°РЅРЅС‹Рµ РґСЂСѓРі РґСЂСѓРіР°.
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
 * РљР»РёРє СЃ РїРѕРІС‚РѕСЂРѕРј РґРѕ РІС‹РїРѕР»РЅРµРЅРёСЏ СѓСЃР»РѕРІРёСЏ. Svelte РіРёРґСЂР°С‚РёСЂСѓРµС‚ СЃС‚СЂР°РЅРёС†Сѓ СѓР¶Рµ РїРѕСЃР»Рµ
 * `domcontentloaded`: РїРµСЂРІС‹Р№ РєР»РёРє РјРѕР¶РµС‚ РїРѕРїР°СЃС‚СЊ РІ В«РјС‘СЂС‚РІСѓСЋВ» РєРЅРѕРїРєСѓ, Рё POST
 * РІРѕРѕР±С‰Рµ РЅРµ СѓР№РґС‘С‚. РџРѕСЌС‚РѕРјСѓ РєР»РёРєР°РµРј, Р¶РґС‘Рј СЂРµР·СѓР»СЊС‚Р°С‚ Рё РїСЂРё РЅРµСѓРґР°С‡Рµ РїРѕРІС‚РѕСЂСЏРµРј.
 */
async function clickUntil(
    button: Locator,
    done: () => Promise<void>,
): Promise<void> {
    for (let attempt = 0; attempt < 3; attempt++) {
        // РљРЅРѕРїРєР° РјРѕР¶РµС‚ Р±С‹С‚СЊ disabled: Р·Р°РїСЂРѕСЃ СѓР¶Рµ СѓС€С‘Р» (processing) Рё РїСЂРѕСЃС‚Рѕ РґРѕР»РіРѕ
        // РёРґС‘С‚ РЅР° РјРµРґР»РµРЅРЅРѕРј СЃС‚РµРЅРґРµ вЂ” С‚РѕРіРґР° РЅРµ РєР»РёРєР°РµРј РїРѕРІС‚РѕСЂРЅРѕ, Р° Р¶РґС‘Рј СЂРµР·СѓР»СЊС‚Р°С‚.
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

    // Рќ4 РїРѕСЃС‚-СЂРµРІСЊСЋ: РЅРѕРІРѕРјСѓ Р°РєРєР°СѓРЅС‚Сѓ РІС‹РґР°С‘С‚СЃСЏ СЂРѕР»СЊ `user` вЂ” РґРѕСЃС‚СѓРїРµРЅ dashboard,
    // Р° РЅРµ СЂРµРґРёСЂРµРєС‚ РЅР° РІРµСЂРёС„РёРєР°С†РёСЋ email (ADR-0013: Р»РѕРєР°Р»СЊРЅРѕ РІРµСЂРёС„РёРєР°С†РёСЏ off).
    // Регистрация тоже ведёт на главную: Dashboard теперь только для стаффа.
    await clickUntil(page.locator('[data-test="register-user-button"]'), () =>
        expect(page).toHaveURL(/^https?:\/\/[^/]+\/$/, { timeout: 20_000 }),
    );

    return user;
}

/**
 * РЈРЅРёРєР°Р»СЊРЅР°СЏ РєРѕРїРёСЏ С„РёРєСЃС‚СѓСЂС‹: СЃРµСЂРІРµСЂ РѕС‚РІРµСЂРіР°РµС‚ РїРѕРІС‚РѕСЂРЅСѓСЋ Р·Р°РіСЂСѓР·РєСѓ С‚РѕРіРѕ Р¶Рµ С„Р°Р№Р»Р°
 * РєР°Рє РґСѓР±Р»РёРєР°С‚ РїРѕ MD5 (`common.upload_duplicate`), РїРѕСЌС‚РѕРјСѓ Рє Р±Р°Р№С‚Р°Рј РґРѕР±Р°РІР»СЏРµС‚СЃСЏ
 * СЃР»СѓС‡Р°Р№РЅС‹Р№ В«С…РІРѕСЃС‚В». PNG Рё MP4 РїРѕСЃР»Рµ IEND/moov С‚Р°РєРѕР№ С…РІРѕСЃС‚ РїРµСЂРµР¶РёРІР°СЋС‚
 * (РїСЂРѕРІРµСЂРµРЅРѕ `identify` Рё `ffprobe`).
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

        // TagInput РєРѕРјРјРёС‚РёС‚ С‚РµРі РїРѕ Enter (РЅРµ РїРѕ РІРІРѕРґСѓ): Р±РµР· СЌС‚РѕРіРѕ РїРѕСЃС‚ СѓР№РґС‘С‚ Р±РµР· С‚РµРіРѕРІ.
        const tags = page.locator('#post-tags');
        await tags.fill(tag);
        await tags.press('Enter');

        // РџРѕСЃР»Рµ Р·Р°РіСЂСѓР·РєРё РєРѕРЅС‚СЂРѕР»Р»РµСЂ СѓРІРѕРґРёС‚ РЅР° `home` вЂ” Р¶РґС‘Рј СѓС…РѕРґ СЃРѕ СЃС‚СЂР°РЅРёС†С‹ Р·Р°РіСЂСѓР·РєРё.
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
 * Р–РґС‘С‚, РїРѕРєР° РїРѕСЃС‚ СЃ С‚РµРіРѕРј СЃС‚Р°РЅРµС‚ РїСѓР±Р»РёС‡РЅРѕ РІРёРґРёРјС‹Рј (РѕР±СЂР°Р±РѕС‚РєР° РјРµРґРёР° РёРґС‘С‚ РІ
 * РѕС‡РµСЂРµРґРё, Р° `pending`-РїРѕСЃС‚ РіРѕСЃС‚СЋ РЅРµ РѕС‚РґР°С‘С‚СЃСЏ вЂ” СЌС‚Рѕ Рё РµСЃС‚СЊ РіРѕС‚РѕРІРЅРѕСЃС‚СЊ).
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
            // РџСЂРµРІСЊСЋ РїРѕСЏРІР»СЏРµС‚СЃСЏ С‡СѓС‚СЊ РїРѕР·Р¶Рµ СЃС‚Р°С‚СѓСЃР° `active`: РєРѕРЅРІРµСЂСЃРёРё Media Library
            // РІС‹РїРѕР»РЅСЏСЋС‚СЃСЏ РѕС‚РґРµР»СЊРЅРѕР№ Р·Р°РґР°С‡РµР№, РїРѕСЌС‚РѕРјСѓ Р¶РґС‘Рј Рё РµРіРѕ.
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
        `РџРѕСЃС‚ СЃ С‚РµРіРѕРј В«${tag}В» РЅРµ СЃС‚Р°Р» РІРёРґРёРјС‹Рј Р·Р° ${timeoutMs} РјСЃ`,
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

    // РЈСЃРїРµС… = С„РѕСЂРјР° СЃР±СЂРѕСЃРёР»Р°СЃСЊ (`onSuccess: form.reset('body')`), Р° РЅРµ В«С‚РµРєСЃС‚ РІРёРґРµРЅВ»:
    // РІ UI РєРѕРјРјРµРЅС‚Р°СЂРёР№ РїСЂРёС…РѕРґРёС‚ broadcast'РѕРј, РµСЃР»Рё WS РґРѕСЃС‚СѓРїРµРЅ.
    await clickUntil(form.locator('button[type=submit]'), () =>
        expect(textarea).toHaveValue('', { timeout: 25_000 }),
    );

    // Р’ СЃС†РµРЅР°СЂРёРё В«Р·Р°РіСЂСѓР·РєР° в†’ РіРѕР»РѕСЃ в†’ РєРѕРјРјРµРЅС‚Р°СЂРёР№В» РїСЂРѕРІРµСЂСЏРµРј СЃРѕС…СЂР°РЅРµРЅРёРµ, РїРѕСЌС‚РѕРјСѓ
    // РїСЂРё РѕС‚СЃСѓС‚СЃС‚РІРёРё broadcast'Р° РїРµСЂРµР·Р°РіСЂСѓР¶Р°РµРј СЃС‚СЂР°РЅРёС†Сѓ (realtime вЂ” РѕС‚РґРµР»СЊРЅС‹Р№
    // СЃС†РµРЅР°СЂРёР№ tests/e2e/realtime.spec.ts).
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
