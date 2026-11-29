#!/usr/bin/env node
/**
 * Проверка контраста цветовых схем (V5, решение D-5, ADR-0022).
 *
 * Считает пары токенов из `resources/css/app.css` по WCAG 2.1 и падает, если:
 *  - текстовый контраст ниже 4.5:1 (AA для обычного текста);
 *  - контраст фокус-ринга/UI-границы ниже 3:1 (AA для нетекстовых элементов).
 *
 * Схемы — это блоки `:root` / `.dark` (схема `default`) и `[data-theme='…']` /
 * `.dark[data-theme='…']` (именованные). Значения `var(--x)` разворачиваются
 * из того же блока, поэтому sidebar-токены проверяются вместе с остальными.
 *
 * Запуск: `node scripts/check-contrast.mjs` (в CI — после prettier).
 */

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const cssPath = resolve(here, '../resources/css/app.css');

/** Порог AA для текста. */
const TEXT_MIN = 4.5;
/** Порог AA для нетекстовых UI-элементов (фокус-ринг). */
const UI_MIN = 3;

/** Пары «текст на фоне», обязанные проходить 4.5:1. */
const TEXT_PAIRS = [
    ['foreground', 'background'],
    ['foreground', 'card'],
    ['card-foreground', 'card'],
    ['popover-foreground', 'popover'],
    ['muted-foreground', 'background'],
    ['muted-foreground', 'card'],
    ['muted-foreground', 'muted'],
    ['primary-foreground', 'primary'],
    ['secondary-foreground', 'secondary'],
    ['accent-foreground', 'accent'],
    ['destructive-foreground', 'destructive'],
    ['sidebar-foreground', 'sidebar'],
    ['sidebar-primary-foreground', 'sidebar-primary'],
    ['sidebar-accent-foreground', 'sidebar-accent'],
];

/** Пары «UI-элемент на фоне», обязанные проходить 3:1. */
const UI_PAIRS = [
    ['ring', 'background'],
    ['ring', 'card'],
];

function parseColor(raw) {
    const value = raw.trim().replace(/^['"]|['"]$/g, '');

    const hex = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec(value);

    if (hex !== null) {
        const digits =
            hex[1].length === 3
                ? hex[1]
                      .split('')
                      .map((char) => char + char)
                      .join('')
                : hex[1];

        return {
            r: parseInt(digits.slice(0, 2), 16) / 255,
            g: parseInt(digits.slice(2, 4), 16) / 255,
            b: parseInt(digits.slice(4, 6), 16) / 255,
        };
    }

    const oklch = /^oklch\(\s*([\d.]+)\s+([\d.]+)\s+([\d.]+)/i.exec(value);

    if (oklch !== null) {
        return oklchToRgb(Number(oklch[1]), Number(oklch[2]), Number(oklch[3]));
    }

    return null;
}

/** OKLCH → sRGB (0..1), с отсечением в gamut. */
function oklchToRgb(lightness, chroma, hueDegrees) {
    const hue = (hueDegrees * Math.PI) / 180;
    const a = chroma * Math.cos(hue);
    const b = chroma * Math.sin(hue);

    const lRoot = lightness + 0.3963377774 * a + 0.2158037573 * b;
    const mRoot = lightness - 0.1055613458 * a - 0.0638541728 * b;
    const sRoot = lightness - 0.0894841775 * a - 1.291485548 * b;

    const l = lRoot ** 3;
    const m = mRoot ** 3;
    const s = sRoot ** 3;

    const linear = [
        4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
        -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
        -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s,
    ];

    const [r, g, b2] = linear.map((channel) =>
        channel <= 0.0031308
            ? 12.92 * channel
            : 1.055 * channel ** (1 / 2.4) - 0.055,
    );

    return {
        r: Math.min(1, Math.max(0, r)),
        g: Math.min(1, Math.max(0, g)),
        b: Math.min(1, Math.max(0, b2)),
    };
}

function channelToLinear(channel) {
    return channel <= 0.03928
        ? channel / 12.92
        : ((channel + 0.055) / 1.055) ** 2.4;
}

function relativeLuminance({ r, g, b }) {
    return (
        0.2126 * channelToLinear(r) +
        0.7152 * channelToLinear(g) +
        0.0722 * channelToLinear(b)
    );
}

function contrast(a, b) {
    const first = relativeLuminance(a);
    const second = relativeLuminance(b);

    const lighter = Math.max(first, second);
    const darker = Math.min(first, second);

    return (lighter + 0.05) / (darker + 0.05);
}

/** Разбор блоков CSS: имя → { selector, tokens }. */
function parseThemes(css) {
    const blocks = [];
    const blockPattern = /(^|\n)([^{}\n]+)\{([^{}]*)\}/g;
    let match;

    while ((match = blockPattern.exec(css)) !== null) {
        const selector = match[2].trim();
        const body = match[3];

        if (!/data-theme|^:root$|^\.dark$/.test(selector)) {
            continue;
        }

        const tokens = {};

        for (const declaration of body.split(';')) {
            const [name, value] = declaration.split(':');

            if (name === undefined || value === undefined) {
                continue;
            }

            const trimmed = name.trim();

            if (!trimmed.startsWith('--')) {
                continue;
            }

            tokens[trimmed.slice(2)] = value.trim();
        }

        blocks.push({ selector, tokens });
    }

    return blocks;
}

/** `var(--x)` → значение токена из того же блока. */
function resolveToken(tokens, name, depth = 0) {
    if (depth > 10) {
        return null;
    }

    const raw = tokens[name];

    if (raw === undefined) {
        return null;
    }

    const reference = /^var\(\s*--([a-z0-9-]+)\s*\)$/i.exec(raw.trim());

    if (reference !== null) {
        return resolveToken(tokens, reference[1], depth + 1);
    }

    return raw;
}

function themeLabel({ selector }) {
    if (selector === ':root') {
        return 'default (day)';
    }

    if (selector === '.dark') {
        return 'default (night)';
    }

    const dark = selector.startsWith('.dark');
    const name =
        /\[data-theme=['"]?([a-z-]+)['"]?\]/.exec(selector)?.[1] ?? selector;

    return `${name} (${dark ? 'night' : 'day'})`;
}

const css = readFileSync(cssPath, 'utf8');
const themes = parseThemes(css);

if (themes.length === 0) {
    console.error(
        'check-contrast: не найдено ни одной цветовой схемы в app.css',
    );
    process.exit(1);
}

let failures = 0;
let checked = 0;

for (const theme of themes) {
    const label = themeLabel(theme);
    const rows = [];

    const check = ([foregroundName, backgroundName], min) => {
        const foregroundRaw = resolveToken(theme.tokens, foregroundName);
        const backgroundRaw = resolveToken(theme.tokens, backgroundName);

        if (foregroundRaw === null || backgroundRaw === null) {
            return;
        }

        const foreground = parseColor(foregroundRaw);
        const background = parseColor(backgroundRaw);

        if (foreground === null || background === null) {
            rows.push({
                pair: `${foregroundName} / ${backgroundName}`,
                ratio: Number.NaN,
                min,
                raw: `${foregroundRaw} / ${backgroundRaw}`,
            });

            return;
        }

        checked += 1;

        const ratio = contrast(foreground, background);

        if (ratio < min) {
            failures += 1;
            rows.push({
                pair: `${foregroundName} / ${backgroundName}`,
                ratio,
                min,
                raw: `${foregroundRaw} / ${backgroundRaw}`,
            });
        }
    };

    TEXT_PAIRS.forEach((pair) => check(pair, TEXT_MIN));
    UI_PAIRS.forEach((pair) => check(pair, UI_MIN));

    if (rows.length > 0) {
        console.log(`\n✗ ${label}`);
        for (const row of rows) {
            const ratio = Number.isNaN(row.ratio)
                ? 'не распознан цвет'
                : `${row.ratio.toFixed(2)}:1`;

            console.log(
                `   ${row.pair.padEnd(42)} ${ratio.padStart(14)}  (нужно ${row.min}:1)  [${row.raw}]`,
            );
        }
    }
}

if (failures > 0) {
    console.error(
        `\ncheck-contrast: ${failures} пар ниже порога AA (проверено ${checked}).`,
    );
    process.exit(1);
}

console.log(
    `check-contrast: все ${checked} пар проходят AA (текст ${TEXT_MIN}:1, UI ${UI_MIN}:1).`,
);
