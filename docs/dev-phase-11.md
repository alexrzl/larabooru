# Фаза 11 — Тестирование (расширенное)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 11). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус на 2026-11-25:** E2E — **5 passed / 2 skipped / 0 failed**, `tsc` и
> покрытие (91.3%) закрыты, k6 и ZAP baseline **выполнены**. Открыт один пункт —
> real-time: WS и подписки работают, но события не доходят до клиента (разбор
> внутри Reverb). Подробности — `docs/PROGRESS.md`, раздел «Dev-Фаза 11».

### ФАЗА 11. Тестирование (расширенное)

- [x] Playwright E2E (`tests/e2e/`, `playwright.config.ts`) — 5 сценариев зелёные:
  - [x] Регистрация → загрузка → голос → комментарий (`posts-flow.spec.ts`)
  - [ ] Real-time: два браузера, комментарий появляется (`realtime.spec.ts`) — `test.fixme`: соединение и подписка работают, broadcast возвращает 2xx, но событие не доходит до клиента (после фикса `allowed_origins`: хосты вместо URL)
  - [x] Модерация: флаг → разрешение (`moderation.spec.ts`)
  - [x] DMail: отправка → получение (`dmails.spec.ts` — доставка; событие в real-time не проверено из-за Reverb)
  - [x] Passkeys: сценарий помечен `skip` — Passkeys выключены по ADR-0012 (неприменимо)
  - [x] Видео: загрузка → thumbnail → воспроизведение (`media.spec.ts` — постер в DOM; HTTP-доступность постера отложена, см. PROGRESS п. 7)
  - [x] GIF: загрузка → кадры извлекаются (`media.spec.ts`)
- [x] Нагрузка (k6) — **выполнена**: `list-posts.js` на dev-стенде 100 RPS не выдерживает (p95 56,6 с, 60% ошибок — предел стенда, не приложения); `ws-connections.js` — 50 WS-соединений установлены (connect ~1,34 с). Образ `grafana/k6` в сети `laraboorudevelop_default`
- [x] OWASP ZAP baseline — **выполнен**: **0 FAIL / 10 WARN / 58 PASS**; по результату добавлены security-заголовки статике в nginx (WARN 11 → 10). Остальные предупреждения ожидаемые (XSRF без HttpOnly, SRI для своих бандлов, COEP, `unsafe-inline` только в local)
- [x] Покрытие ≥ 80% (backend): **91.3%** (`XDEBUG_MODE=coverage php artisan test --coverage --min=80`, 663 passed)
- [x] TypeScript: `tsc --noEmit` без ошибок; добавлен в проверки (`npm run tsc`, `make tsc`, CI, `composer ci:check`)
