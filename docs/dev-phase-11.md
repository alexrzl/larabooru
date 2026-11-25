# Фаза 11 — Тестирование (расширенное)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 11). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус на 2026-11-25:** E2E — **5 passed / 2 skipped / 0 failed**, `tsc` и
> покрытие (91.3%) закрыты. Осталось: real-time (блокер — Reverb закрывает WS),
> нагрузка k6 и OWASP ZAP. Подробности — `docs/PROGRESS.md`, раздел «Dev-Фаза 11».

### ФАЗА 11. Тестирование (расширенное)

- [x] Playwright E2E (`tests/e2e/`, `playwright.config.ts`) — 5 сценариев зелёные:
  - [x] Регистрация → загрузка → голос → комментарий (`posts-flow.spec.ts`)
  - [ ] Real-time: два браузера, комментарий появляется (`realtime.spec.ts`) — `test.fixme`: Reverb в dev-контуре закрывает WS-соединение (клиент с верным ключом получает `close`, handshake отвечает 500 без логов). Сценарий готов, включится после починки Reverb
  - [x] Модерация: флаг → разрешение (`moderation.spec.ts`)
  - [x] DMail: отправка → получение (`dmails.spec.ts` — доставка; событие в real-time не проверено из-за Reverb)
  - [x] Passkeys: сценарий помечен `skip` — Passkeys выключены по ADR-0012 (неприменимо)
  - [x] Видео: загрузка → thumbnail → воспроизведение (`media.spec.ts` — постер в DOM; HTTP-доступность постера отложена, см. PROGRESS п. 7)
  - [x] GIF: загрузка → кадры извлекаются (`media.spec.ts`)
- [ ] Нагрузка (k6): скрипты `tests/load/list-posts.js` (100 RPS) и `tests/load/ws-connections.js` (50 WS) готовы; прогон через образ `grafana/k6` — не выполнялся
- [ ] OWASP ZAP baseline — не выполнялся (нужен образ `ghcr.io/zaproxy/zaproxy:stable`)
- [x] Покрытие ≥ 80% (backend): **91.3%** (`XDEBUG_MODE=coverage php artisan test --coverage --min=80`, 663 passed)
- [x] TypeScript: `tsc --noEmit` без ошибок; добавлен в проверки (`npm run tsc`, `make tsc`, CI, `composer ci:check`)
