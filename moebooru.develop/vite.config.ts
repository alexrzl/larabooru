import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import { svelte } from '@sveltejs/vite-plugin-svelte';
import tailwindcss from '@tailwindcss/vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { readFileSync } from 'node:fs';
import { defineConfig, lazyPlugins } from 'vite-plus';

const isSvelteCheck = process.argv.some((argument) =>
    argument.includes('svelte-check'),
);

/**
 * WSL + проект на Windows-диске (`/mnt/d/...`): inotify через 9p не работает,
 * Vite не замечает правки и отдаёт закэшированные модули (браузер показывает
 * старую страницу). В этом окружении включаем polling; на нативном Linux,
 * Windows и macOS он не нужен и только жжёт CPU.
 */
const isWsl = (() => {
    if (process.platform !== 'linux') {
        return false;
    }

    try {
        return readFileSync('/proc/version', 'utf8')
            .toLowerCase()
            .includes('microsoft');
    } catch {
        return false;
    }
})();

/**
 * Polling для отслеживания файлов: в WSL включается автоматически (см. выше),
 * вручную — `VITE_USE_POLLING=true` (С37 пост-ревью: переменная была описана
 * в README, но нигде не читалась). В Docker-сервисе `vite` она прокидывается
 * через `docker-compose.yml`, при запуске на хосте — через окружение процесса.
 */
const usePolling = isWsl || process.env.VITE_USE_POLLING === 'true';

if (isSvelteCheck) {
    process.env.LARAVEL_BYPASS_ENV_CHECK ??= '1';
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        tailwindcss(),
        svelte(),
        wayfinder({
            formVariants: true,
        }),
    ]),
    server: {
        // Vite запускается и на хосте, и в Docker (--host 0.0.0.0).
        // Без явного origin Laravel пишет в public/hot адрес 0.0.0.0:5173,
        // который браузер не открывает — страница остаётся пустой.
        origin: 'http://localhost:5173',
        // Страницу открывают и как localhost:8000, и как 127.0.0.1:8000 —
        // оба origin должны быть разрешены, иначе браузер режет ассеты с Vite.
        cors: {
            origin: ['http://localhost:8000', 'http://127.0.0.1:8000'],
        },
        hmr: {
            host: 'localhost',
        },
        watch: {
            // В WSL на /mnt/d без polling правки не доходят до dev-сервера.
            usePolling,
            interval: 300,
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            // Н12 пост-ревью 2026-11-23: `components/ui/*` больше не исключаем из
            // линта — это наши компоненты, а не сгенерированный код (266 файлов,
            // 0 предупреждений). Из форматирования они остаются исключены —
            // массовый рефакторинг примитивов планом сознательно не делается (§7).
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});
