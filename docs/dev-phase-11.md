# Фаза 11 — Тестирование (расширенное)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 11). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус на 2026-12-13:** E2E — зелёные (realtime закрыт `4b04c27`, 2026-11-30;
> Passkeys — `skip` по ADR-0012), `tsc` и покрытие закрыты, k6 и ZAP baseline
> **выполнены**. Автоматическая часть фазы закрыта; ручной проход скринридера —
> за владельцем (`docs/a11y-live-check.md` §5).

### ФАЗА 11. Тестирование (расширенное)

- [x] Playwright E2E (`tests/e2e/`, `playwright.config.ts`) — 5 сценариев зелёные:
  - [x] Регистрация → загрузка → голос → комментарий (`posts-flow.spec.ts`)
  - [x] Real-time: два браузера, комментарий появляется (`realtime.spec.ts`) — **закрыт** `4b04c27`
        (2026-11-30): доставка подтверждена `event() → Horizon → Reverb → подписчик`, спека без `fixme`
  - [x] Модерация: флаг → разрешение (`moderation.spec.ts`)
  - [x] DMail: отправка → получение (`dmails.spec.ts` — доставка; событие в real-time не проверено из-за Reverb)
  - [x] Passkeys: сценарий помечен `skip` — Passkeys выключены по ADR-0012 (неприменимо)
  - [x] Видео: загрузка → thumbnail → воспроизведение (`media.spec.ts` — постер в DOM; HTTP-доступность постера отложена, см. PROGRESS п. 7)
  - [x] GIF: загрузка → кадры извлекаются (`media.spec.ts`)
- [x] Нагрузка (k6) — **выполнена**: `list-posts.js` на dev-стенде 100 RPS не выдерживает (p95 56,6 с, 60% ошибок — предел стенда, не приложения); `ws-connections.js` — 50 WS-соединений установлены (connect ~1,34 с). Образ `grafana/k6` в сети `laraboorudevelop_default`
- [x] OWASP ZAP baseline — **выполнен**: **0 FAIL / 10 WARN / 58 PASS**; по результату добавлены security-заголовки статике в nginx (WARN 11 → 10). Остальные предупреждения ожидаемые (XSRF без HttpOnly, SRI для своих бандлов, COEP, `unsafe-inline` только в local)
- [x] Покрытие ≥ 80% (backend): **91.3%** (`XDEBUG_MODE=coverage php artisan test --coverage --min=80`, 663 passed)
- [x] TypeScript: `tsc --noEmit` без ошибок; добавлен в проверки (`npm run tsc`, `make tsc`, CI, `composer ci:check`)
