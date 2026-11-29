# ADR-0022. Темы интерфейса: день/ночь + цветовые схемы (`data-theme`)

- **Статус:** принято
- **Дата:** 2026-11-18
- **Пункт:** новая фича (раздела про оформление в мастер-документах нет — правок ТЗ не требует)
- **Источник:** `TZ_DEVELOPER.md` 10 (Inertia/props), `docs/ai-phase-06.md` (страница приёмки компонентов)
- **Связанные:** ADR-0017 (конвенции docs), `resources/css/app.css`, `resources/js/lib/theme.svelte.ts`, `app/Http/Middleware/HandleAppearance.php`

## Контекст

Starter kit давал только светлую/тёмную/системную тему: класс `.dark` на `<html>` + cookie `appearance` + localStorage. Запрошены популярные цветовые схемы, каждая — в дневном и ночном варианте. Механизм должен: не ломать уже работающую настройку день/ночь, не мигать при загрузке (значение нужно до гидрации) и работать как в приложении, так и на dev-странице приёмки компонентов.

## Решение

1. **Две независимые оси.** `appearance` (`light|dark|system`) — как было: класс `.dark` + `documentElement.style.colorScheme`. `color-scheme` — палитра: атрибут `data-theme` на `<html>`.
2. **Схемы (7 + базовая):** `default` (нейтральная схема starter kit), `nord`, `dracula`, `solarized`, `gruvbox`, `catppuccin`, `tokyo-night`, `rose-pine`. Каждая — два набора токенов в `resources/css/app.css`: `[data-theme='…']` (день) и `.dark[data-theme='…']` (ночь).
3. **Хранение:** localStorage `color-scheme` + cookie `color_scheme` (год, `SameSite=Lax`) — по аналогии с `appearance`. Cookie **не шифруется** (`bootstrap/app.php`, `encryptCookies(except: […])`), иначе Blade не прочитает её до гидрации.
4. **Без мигания:** `HandleAppearance` шарит `colorScheme` в Blade, `resources/views/app.blade.php` пишет `data-theme="{{ $colorScheme ?? 'default' }}"` на `<html>`.
5. **UI выбора:** `components/ColorSchemeTabs.svelte` (палитра) и `components/AppearanceTabs.svelte` (день/ночь/система). Свотч схемы рендерится токенами самой схемы (`data-theme` на превью + класс `dark`, если активен ночной режим), поэтому превью честное и hex-значения не дублируются в TS. Оба переключателя стоят на странице «Внешний вид» и на dev-странице приёмки `GET /dev/ui-kit`.
6. **Ограничения:** схемы не переопределяют `--chart-*` (графики — Фаза 8) и переиспользуют sidebar-токены через `var(--card)`/`var(--primary)` и т.п.

## Последствия

- Новая схема = блок CSS (день) + блок CSS (ночь) + значение в `COLOR_SCHEMES` (`resources/js/types/ui.ts`). PHP-правок не требует.
- Имена схем попадают в cookie и localStorage: переименование = миграция значений у пользователей (не делаем).
- Проверка: `tests/Feature/AppearanceThemeTest.php` — Blade отдаёт `data-theme` и `class="dark"` по cookie; типы и сборка проверяют остальное.
- Переключение мгновенное и без сетевых запросов: схемы — это наборы CSS-переменных, а не отдельные файлы.
- Токены схем — обычные hex; базовые `:root`/`.dark` остались в OKLCH. Смешение форматов допустимо, но новые схемы пишем в hex (проще сверять с палитрами-первоисточниками).

## Дополнение от 2026-11-29: контраст AA (ревью 2026-11-28, V5/D-5)

Ревью посчитало контраст всех схем и нашло пары ниже WCAG AA: `solarized` — 2.2–2.8:1 на `muted-foreground` (подписи, метаданные), `--ring` в светлой теме — 1.45:1 (при пороге 3:1), кнопки (`primary-foreground` на `primary`) — 3.4–4.3:1 в 5 схемах. Причина — палитры брались «как в первоисточнике», без проверки на читаемость.

Что изменено в `resources/css/app.css`:

1. **Порог:** текст — ≥ 4.5:1 (AA), фокус-ринг/UI-границы — ≥ 3:1.
2. **`--ring` базовой схемы** пересчитан: день `oklch(0.45 0 0)`, ночь `oklch(0.62 0 0)` (было 0.87/0.44 — кольцо почти невидимо). У полей убран `ring-ring/50` (полупрозрачность давала ≈1.2:1), теперь кольцо сплошное.
3. **`--destructive-foreground`** — это цвет текста *на* заливке `destructive`, а не оттенок красного: в базовой светлой схеме он совпадал с `--destructive` (1:1 → «красное на красном»), теперь `oklch(0.985 0 0)`. `Button`/`Badge` используют токен вместо `text-white` (V18).
4. **Палитры именованных схем** подтянуты минимальными сдвигами L при сохранении оттенка: `solarized` (foreground/card-foreground/muted-foreground/primary/destructive), `gruvbox`/`rose-pine`/`catppuccin`/`tokyo-night`/`dracula`/`nord` — `muted-foreground` и `primary`/`destructive`. Это осознанное отклонение от «канонических» значений первоисточников ради AA.
5. **Sidebar-токены** `--sidebar-primary-foreground`/`--sidebar-accent-foreground` теперь `var(--primary-foreground)`/`var(--accent-foreground)` — раньше в ночной базовой схеме они были белым на белом (1:1).

Проверка автоматизирована: `node scripts/check-contrast.mjs` (шаг CI). Скрипт парсит блоки схем, разворачивает `var(--x)`, считает контраст (hex и OKLCH → sRGB) и падает при паре ниже порога. Добавление схемы без прогона скрипта больше не проходит CI.

## Альтернативы

| Альтернатива | Почему отклонена |
|---|---|
| Отдельный CSS-файл на схему (lazy-load) | Лишние запросы и мигание при переключении; токенов мало, они дешёвые |
| Только `prefers-color-scheme` с одной палитрой | Не даёт выбора палитры, который запрошен |
| Схема как настройка в БД (`user_settings`) | Нужна миграция и синхронизация; для гостя не работает, а cookie/localStorage работает и без аккаунта |
| Плагин тем Tailwind | Для Tailwind 4 + shadcn-токенов first-party механизма нет |
