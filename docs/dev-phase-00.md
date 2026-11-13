# Фаза 0 — Архитектурные решения и документация

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 0). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).
>
> **Статус: закрыта 2026-11-13.** Все решения зафиксированы в [`docs/adr/`](adr/README.md) (ADR-0001…ADR-0017). Открытые вопросы, требующие правки мастер-документов, перечислены в [`docs/adr/README.md`](adr/README.md) и [`docs/PROGRESS.md`](PROGRESS.md).

### ФАЗА 0. Архитектурные решения и документация 🔗

- [x] Утвердить финальную схему БД (раздел 4) → [ADR-0001](adr/0001-database-schema.md)
- [x] Утвердить список ролей и разрешений (раздел 5) → [ADR-0002](adr/0002-rbac-roles-and-permissions.md)
- [x] Утвердить список broadcast-каналов и событий (раздел 6) → [ADR-0003](adr/0003-realtime-reverb.md)
- [x] Утвердить форматы геометрии заметок (раздел 7.3) → [ADR-0011](adr/0011-notes-geometry-format.md)
- [x] Утвердить формат `tags_string` / `tags_array` в `posts` → [ADR-0010](adr/0010-post-tags-format.md)
- [x] Утвердить формат ответа API (JSON:API — раздел 7.1) → [ADR-0009](adr/0009-api-jsonapi-cursor-pagination.md)
- [x] Решить по Passkeys: включать на старте (Fortify `Features::passkeys()`) или заложить поля в миграции, а включить позже → [ADR-0012](adr/0012-passkeys.md) (таблица сейчас, включение позже)
- [x] **Зафиксировать медиа-стек** (раздел 1.4): выбрать драйвер (`Imagick` — рекомендуется, `libvips` — опционально), подтвердить необходимость `Spatie Media Library` (если да — добавить в 1.4.2), подтвердить поддержку видео на старте (WebM/MP4) → [ADR-0006](adr/0006-media-stack-imagick-ffmpeg.md) (Imagick), [ADR-0007](adr/0007-spatie-media-library.md) (**Media Library нужна**), [ADR-0008](adr/0008-video-posts.md) (WebM + MP4)
- [x] **Создать `docs/props-contract.md`** — зафиксировать props для ключевых страниц (раздел 10.3) → файл создан; объём зафиксирован в [ADR-0017](adr/0017-ai-docs-conventions.md)
- [x] **Согласовать формат псевдокода** (раздел 11) и правило «AI пишет псевдокод для задач из списка `TZ_AI.md` 0.5» → [ADR-0017](adr/0017-ai-docs-conventions.md) (раздел 11 как есть, список 0.5 без изменений)
- [x] Создать ADR в `docs/adr/`: real-time (Reverb), поиск (`tsvector`), хранение файлов (локальный диск), RBAC (spatie), JSON:API, медиа-стек (Imagick + FFMpeg) → [ADR-0003](adr/0003-realtime-reverb.md), [ADR-0004](adr/0004-search-tsvector.md), [ADR-0005](adr/0005-file-storage-local-disk.md), [ADR-0002](adr/0002-rbac-roles-and-permissions.md), [ADR-0009](adr/0009-api-jsonapi-cursor-pagination.md), [ADR-0006](adr/0006-media-stack-imagick-ffmpeg.md); индекс — [docs/adr/README.md](adr/README.md)
- [x] Согласовать окружения: dev / staging / prod → [ADR-0015](adr/0015-environments-and-hosting.md) (local / staging / prod; staging — на том же сервере, что prod)
- [x] Согласовать провайдера email (SMTP / Mailgun / Postmark) → [ADR-0016](adr/0016-email-provider.md) (SMTP; на local — `log`/Mailpit)
- [x] Решить по 2FA → [ADR-0013](adr/0013-auth-policy.md) (TOTP опционален для всех ролей)
- [x] Решить по гостевому доступу → [ADR-0013](adr/0013-auth-policy.md) (гость — только чтение, матрица 5.3 без изменений)
- [x] Решить по регистрации: открытая / инвайты / аппрув → [ADR-0013](adr/0013-auth-policy.md) (открытая; верификация email — конфигом)
- [x] Решить по видео-постам (WebM/MP4): поддерживать на старте или только изображения/GIF → [ADR-0008](adr/0008-video-posts.md) (WebM + MP4 на старте)
- [x] Решить по лимитам загрузки для ролей → [ADR-0014](adr/0014-upload-limits.md) (50 МБ изображение / 500 МБ видео для всех авторизованных)
- [x] Решить по хостингу → [ADR-0015](adr/0015-environments-and-hosting.md) (отложено до Фазы 12; требования к prod зафиксированы)

**Приёмка фазы 0:** ADR-файлы созданы, `docs/props-contract.md` создан, формат псевдокода согласован, медиа-стек зафиксирован. ✅

**Осталось после закрытия (не блокирует старт, отдельные PR):**

- [x] Правка `TZ_DEVELOPER.md` 1.4.2, 1.1 и раздела 8 + `TZ_AI.md` 1.2 + `docs/ai-phase-01.md`, `docs/dev-phase-01.md`: `spatie/laravel-medialibrary` из «опционально» в обязательные — **сделано 2026-11-13** (ADR-0007)
- [x] Правка `TZ_DEVELOPER.md` 4.2 и 6.2 + `docs/dev-phase-06.md`: `normalizeName()` — нормализация ввода, в БД подчёркивания; добавлен явный формат `tags_array`/`tags_string` — **сделано 2026-11-13** (ADR-0010)
- [ ] Выбор хостинга prod перед Фазой 12 (ADR-0015)

---
