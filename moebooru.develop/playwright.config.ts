import { defineConfig, devices } from '@playwright/test';

/**
 * E2E (Dev-Фаза 11). Стенд — dev-контур из docker compose (`:8000`),
 * поэтому сценарии идут последовательно (workers: 1) и создают свои данные
 * (уникальные пользователи/теги), чтобы прогоны не мешали друг другу.
 *
 * Запуск: `npm run e2e` (или `npx playwright test tests/e2e/posts-flow.spec.ts`).
 */
export default defineConfig({
    testDir: './tests/e2e',
    // Стенд — dev-контур на Windows-bind-mount: после прогрева запрос занимает
    // 1–7 с, поэтому таймауты подняты (в CI на Linux они далеки от предела).
    timeout: 300_000,
    expect: { timeout: 60_000 },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8000',
        locale: 'ru-RU',
        actionTimeout: 60_000,
        navigationTimeout: 120_000,
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        video: 'off',
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
});
