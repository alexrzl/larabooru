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

## Альтернативы

| Альтернатива | Почему отклонена |
|---|---|
| Отдельный CSS-файл на схему (lazy-load) | Лишние запросы и мигание при переключении; токенов мало, они дешёвые |
| Только `prefers-color-scheme` с одной палитрой | Не даёт выбора палитры, который запрошен |
| Схема как настройка в БД (`user_settings`) | Нужна миграция и синхронизация; для гостя не работает, а cookie/localStorage работает и без аккаунта |
| Плагин тем Tailwind | Для Tailwind 4 + shadcn-токенов first-party механизма нет |
