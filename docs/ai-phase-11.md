# AI-фаза 11 — Финальная сборка (базовая)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 11». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 11. Финальная сборка (базовая)

- [x] README с инструкцией запуска (Laravel 13 + Svelte starter kit + медиа-зависимости) — сделано 2026-11-23: `larabooru.develop/README.md` (стек, требования, быстрый старт через Docker и без него, WSL-ловушка с polling, три режима почты, API v1, роли, команды проверок, аналитика/производительность, известные ловушки)
- [x] Актуальный `.env.example` — сделано: добавлены `ANALYTICS_*` (сбор/агрегация/retention/внешняя), `SECURITY_*` (CSP, HSTS, SSRF), `HASH_DRIVER`, `SESSION_SECURE_COOKIE`, `PREVENT_LAZY_LOADING`, `SLOW_QUERY_MS`, `MODERATION_AUTOFLAG_THRESHOLD` с комментариями
- [x] Все TODO вычищены или оформлены задачами — сделано 2026-11-23: в `app/` **0** вхождений `TODO:`; последняя заготовка `UpdateArtistAction` реализована (правка имени/группы/ссылок с дедупликацией по `normalized_url`, тесты). Незакрытые работы оформлены в чек-листах фаз и в CI-заготовке деплоя (ADR-0015)
- [x] CI (GitHub Actions): Pint + Pest + TypeScript check + build Svelte — уже было: `.github/workflows/tests.yml` (Pint, PHPStan level 7, Pest с `--coverage --min=70`, `npm run types:check`, `npm run build`, сборка prod-образа; job деплоя выключен до выбора хостинга)
- [x] `npm run build` без ошибок — проверено 2026-11-23: сборка проходит (exit 0), `svelte-check` 0/0, `vp check` чисто

---
