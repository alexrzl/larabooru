# План волны 37 — Sentry/алерты (1.4), кодовые follow-up’ы (3.1–3.3), доки (3.6)

> Основание: план остатка от 2026-12-13 (операции стенда + follow-up’ы ревью).
> Шаг 6 ревью закрыт, стенд `ee44d38`, CI зелёный. В этом заходе — только
> 1.4, 3.1, 3.2, 3.3, 3.6. HTTPS, gzip, бэкапы и прод-контур — следующие заходы.

## 1. 1.4 Sentry + алерты

### 1.1. Backend (Sentry Laravel уже установлен, DSN пуст)

1. `.env.production.example`: добавить `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT=production`,
   `SENTRY_RELEASE`, `SENTRY_TRACES_SAMPLE_RATE=0.1`, `SENTRY_SEND_DEFAULT_PII=false`.
2. `.env.example`: недостающие ключи (`SENTRY_RELEASE`, `SENTRY_SEND_DEFAULT_PII`)
   с комментариями; `EnvExampleTest` сам проверит полноту.
3. `scripts/deploy-stand.sh`: идемпотентно писать `SENTRY_RELEASE=<target-sha>`
   рядом с `APP_VERSION` — релиз в Sentry совпадает с `/health`.
4. Проверка: на стенде (после DSN от владельца) —
   `php artisan sentry:test`, событие в Sentry, в issue виден `release` и
   `environment=production`; `SENTRY_SEND_DEFAULT_PII=false` (без e-mail/IP).
5. `config/sentry.php` не правим без нужды; если понадобится — `before_send`
   для шумных 4xx (по умолчанию SDK не репортит `ValidationException`/
   `AuthenticationException` — проверить на тестовом 422/404).

### 1.2. Frontend (`@sentry/svelte` уже в зависимостях)

1. Раскомментировать ленивый блок в `resources/js/app.ts` (он есть, отключён
   из-за старого бага `@sentry/browser-utils` при SPA-навигации): инициализация
   только при непустом `VITE_SENTRY_DSN`, динамический `import('@sentry/svelte')`.
2. `VITE_SENTRY_TRACES_SAMPLE_RATE`, `VITE_SENTRY_RELEASE` — в оба env-примера;
   release = тот же sha (через `VITE_...` на сборке или `SENTRY_RELEASE`).
3. Проверка: `npm run build` без DSN (блок не грузится, бандл не растёт),
   в браузере на стенде — консоль чистая; после DSN — тестовая ошибка видна в Sentry.

### 1.3. Алерты и uptime (владелец + документация)

- Sentry: правила «new issue», «error rate > 1% за 5 мин», «5xx», «failed jobs»
  (Sentry Cron/внешний монитор).
- Внешний uptime-монитор на `GET /health` (раз в минуту, алерт при не-200).
- `docs/deploy.md` + `docs/deploy-stand.md`: раздел «Sentry и мониторинг» —
  где DSN (секрет), как проверить `sentry:test`, какие алерты включены, кто получает.

**Решение владельца:** создать Sentry-проекты (backend/frontend) и дать DSN.
Без DSN делаем пункты 1.1–1.2 (код/конфиг/доки), живая проверка — после DSN.

## 2. 3.1 — синхронизация `tags_array` в откате и смене категории

Сейчас `RenameTagAction` синхронизирует `posts.tags_array`/`tags_string` сразу
(шаг 4), а `TagHistoryService::revert` и `TagManagementService::changeCategory`
меняют `name`/`category` без `PostTagArrays::syncForTag` — выравнивает только
ночная сверка `tags:reconcile-arrays`.

1. `TagHistoryService::revert`: обернуть изменение атрибутов в `DB::transaction`,
   после `update` при смене `name` или `category` — `PostTagArrays::syncForTag`,
   затем (после транзакции) `RewriteTagArraysJob` для `post:*`/related-кэша.
2. `TagManagementService::changeCategory`: транзакция + `PostTagArrays::syncForTag`
   + dispatch `RewriteTagArraysJob`. `TagBulkService` уже держит транзакцию и
   `lockForUpdate` — вложенная транзакция безопасна.
3. Тесты (`TagRenameSyncTest`): откат переименования сразу обновляет
   `tags_array`; смена категории через bulk сразу пересортировывает
   `tags_string` (без запуска сверки); job инвалидации диспатчится.
4. Живьём: переименовать тег → откатить историю, сменить категорию пачкой —
   `tags:reconcile-arrays` сразу «Расхождений нет».

## 3. 3.2 — мягко удалённая цель алиаса при одобрении

`ApproveTagAliasAction` берёт `Tag::query()->whereKey(...)->first()` — soft-deleted
цель не видна (глобальный scope), и алиас одобряется «в пустоту».

1. Загружать цель `Tag::withTrashed()`; если `null` или `trashed()` —
   `ValidationException` (`common.alias_target_missing`, ru/en), алиас остаётся
   `is_pending`, журнал/job не пишутся.
2. Тесты: soft-deleted цель → 422 (веб и API), флаг `is_pending` не снят,
   `ModerationAction`/`ApplyTagAliasJob` не созданы; обычный путь — как раньше.
3. Живьём: создать тег+алиас, мягко удалить цель, одобрить → 422,
   алиас `pending`, затем восстановление цели → одобрение проходит.

## 4. 3.3 — один `PostStatusChanged` на смену статуса

`PostObserver::updated()` уже шлёт `PostStatusChanged` при смене `status`, а
`ResolveFlagAction` (ветка `delete_post`) и `AutoFlagPostJob` делают это ещё раз.

1. Убрать явные `PostStatusChanged::dispatch()` из действия и джобы — единственный
   источник события — наблюдатель (как у всех остальных смен статуса).
2. Тесты (`ModerationFlowTest`, `BroadcastEventsTest`): ровно одно событие на
   «resolve с удалением» и на авто-флаг; без удаления — ноль; поведение
   уведомлений/аналитики не меняется.
3. Живьём: в логах/`Event::fake` — одно событие; Sentry/Horizon без дублей
   broadcast, если включён Reverb.

**Решение/риск:** событие из наблюдателя уходит внутри транзакции; broadcast
уходит после коммита (`after_commit` из шага 3), синхронные слушатели уже так
работают для остальных смен статуса — принимаем единый путь.

## 5. 3.6 — гигиена документации

1. `docs/dev-phase-11.md`: realtime — `[x]` (закрыт `4b04c27`, 2026-11-30);
   обновить вводный статус.
2. `docs/dev-phase-12.md`: multi-stage Docker — `[x]` (волна 5, `68d8a37`);
   supervisor — `[x]` (VPS supervisor + отдельные контейнеры, решение
   зафиксировано); gzip в Docker — `[x]`; gzip на VPS — оставить `[ ]` (пункт
   1.2 следующего захода); SSL/бэкапы/Sentry — `[ ]` со ссылками на план.
3. `docs/plan-wave-33.md`: 6.5 — `[x]` (волна 36).
4. `docs/plan-wave-6.md`: тач-цели и D14/D16 — пометить закрытыми/перенесёнными
   (тач-цели закрыты волнами 6–7, gzip/TLS — в текущем плане).
5. `docs/PROGRESS.md`: убрать/пометить устаревшие «Dependabot» и «Волна 6»
   пункты, закрыть открытый вопрос «автор не видит свой pending/flagged»
   (в `PostPolicy::view` автор уже видит); добавить блок «План следующих работ»
   со ссылкой на этот план и на остаток (HTTPS, gzip, бэкапы, Sentry-алерты, прод).
6. Проверка: ссылки/checklist не врут; `EnvExampleTest` зелёный.

## 6. Порядок и гейты

1. **3.1 → 3.2 → 3.3** (код+тесты; каждая — отдельный коммит).
2. **3.6** (доки одним коммитом).
3. **1.4** (конфиг/код/доки; живая проверка — после DSN).
4. Гейты после каждого батча: целевые Pest-файлы, Pint, PHPStan L7;
   перед выкладкой — полный Pest через CI.
5. Выкладка на стенд после зелёного CI, затем живые проверки из разделов 2–4;
   `sentry:test` — после DSN.

## 7. Решения, которые нужны

1. **Sentry DSN:** создать проекты сейчас (backend + frontend) или делать
   обвязку без DSN, а включить позже?
2. **Алерты/uptime:** кто заводит правила в Sentry и внешний монитор — владелец
   (нужен аккаунт) или я подготовлю чек-лист/шаги?
3. **3.3:** согласен ли единый источник события — наблюдатель (убрать явные
   dispatch)? Альтернатива — оставить явные и научить наблюдатель пропускать
   эти два пути, но это сложнее и легче забыть.

## 8. Статус (2026-12-13)

- [x] 3.1 — синхронизация в откате и смене категории + тесты.
- [x] 3.2 — мягко удалённая цель алиаса → 422, алиас `pending`.
- [x] 3.3 — единый источник `PostStatusChanged` (наблюдатель).
- [x] 3.6 — чекбоксы фаз/планов, снят устаревший вопрос, «План следующих работ».
- [x] 1.4 — ключи Sentry, `SENTRY_RELEASE=<sha>`, фронтенд-блок, тест, доки.
- [ ] 1.4-живое — `sentry:test`, событие в Sentry, алерты и uptime — после DSN владельца.
- CI `49145373448` — зелёный; стенд `1f64bde`; живые проверки 3.1–3.3 пройдены.

## 9. Осталось из плана остатка

HTTPS, gzip, ежедневные бэкапы PG/медиа, Sentry DSN/алерты/uptime, Dependabot-триаж
(`#22/#21/#20/#19/#14` + закрыть `#8/#7/#5`), прод-контур (Фаза 0/12).
