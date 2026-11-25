# Фаза 11 — Тестирование (расширенное)

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 11). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус на 2026-11-25:** частично. Закрыты `tsc --noEmit` и покрытие (91.3%),
> каркас Playwright с 7 сценариями и k6-скрипты готовы; 1 E2E-сценарий зелёный,
> 5 требуют доводки (причины — в `docs/PROGRESS.md`, раздел «Dev-Фаза 11»).
> Нагрузка k6 и OWASP ZAP ещё не запускались.

### ФАЗА 11. Тестирование (расширенное)

- [ ] Playwright E2E (`tests/e2e/`, `playwright.config.ts`):
  - [x] Регистрация → загрузка → голос → комментарий (`posts-flow.spec.ts`, зелёный)
  - [ ] Real-time: два браузера, комментарий появляется (`realtime.spec.ts` — второй клиент не получает событие; broadcast при этом работает, см. PROGRESS)
  - [ ] Модерация: флаг → разрешение (`moderation.spec.ts` — не найдены маркеры очереди `/admin/flagged`)
  - [ ] DMail: отправка → получение в real-time (`dmails.spec.ts` — WS/URL после отправки)
  - [x] Passkeys: сценарий помечен `skip` — Passkeys выключены по ADR-0012 (неприменимо)
  - [ ] Видео: загрузка → thumbnail → воспроизведение (`media.spec.ts` — `readyState` 0)
  - [ ] GIF: загрузка → кадры извлекаются (`media.spec.ts` — кадры не дождались обработки)
- [ ] Нагрузка (k6): скрипты `tests/load/list-posts.js` (100 RPS) и `tests/load/ws-connections.js` (50 WS) готовы; прогон через образ `grafana/k6` — не выполнялся
- [ ] OWASP ZAP baseline — не выполнялся (нужен образ `ghcr.io/zaproxy/zaproxy:stable`)
- [x] Покрытие ≥ 80% (backend): **91.3%** (`XDEBUG_MODE=coverage php artisan test --coverage --min=80`, 663 passed)
- [x] TypeScript: `tsc --noEmit` без ошибок; добавлен в проверки (`npm run tsc`, `make tsc`, CI, `composer ci:check`)
