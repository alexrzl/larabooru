# Фаза 6 — Сложная бизнес-логика

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 6). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 6. Сложная бизнес-логика

> **Все операции Фазы 6 реализуются как Actions или Services** (раздел 1.3).
> Для каждой задачи из списка `TZ_AI.md` 0.5 AI создал **псевдокод** в `docs/pseudocode/{Module}/{ActionName}.md` (раздел 11) + заготовку Action/Service с `// TODO`.
> Разработчик:
> - читает псевдокод;
> - задаёт вопросы AI, если нереализуемо или непонятно (цикл «AI уточняет»);
> - реализует логику;
> - документирует отклонения в PR и в `docs/pseudocode/`;
> - не трогает сигнатуры контроллеров (только тела Actions/Services, если требуется — обновить props-контракт, раздел 10.4).

#### 6.1. Голосование и рейтинг
- [x] `app/Actions/Posts/VotePostAction.php` — проверка (не свой пост, не повторно), создание `PostVote` — сделано 2026-11-22: свой/повторный → 422, неактивный пост → 422, гонка ловится `UniqueConstraintViolationException`; отзыв — `remove()` (маршрут `DELETE /posts/{post}/vote`)
- [x] `PostVoteObserver` — пересчёт `posts.score` — уже был реализован (счётчики + троттлинг broadcast `PostScoreChanged` 5 с); в действии не дублируется
- [x] Уникальный constraint + обработка ошибки — `post_votes_user_id_post_id_unique` + предпроверка и перехват нарушения
- [x] API `POST /api/v1/posts/{ulid}/vote`, `DELETE` — web-маршруты `posts.vote` / `posts.unvote` готовы (UI использует их); `/api/v1`-версия — Фаза 7 (Sanctum + лимиты)
- [x] Svelte `components/posts/VoteWidget.svelte` — оптимистичный UI с откатом — создан 2026-11-22, встроен в `pages/posts/Show.svelte`; `post.my_vote` добавлен в props (контракт 10.3)

#### 6.2. Теги: алиасы и импликации
- [x] `app/Services/Tags/TagResolverService.php` — сделано 2026-11-22:
  - `resolve(array $names): array` — применение алиасов — цепочки, защита от циклов (10 шагов → 422), только одобренные
  - `applyImplications(array $ids): array` — транзитивные импликации — BFS по одобренным, без повторов
  - `normalizeName(string): string` — приведение ввода к формату БД: `trim`, нижний регистр, пробелы → `_` (`Cat Ears` → `cat_ears`); формат хранения — 4.2, ADR-0010
- [x] `app/Actions/Tags/UpdatePostTagsAction.php` — единая точка: resolve + implications + history + observers + заполнение `tags_array`/`tags_string` в каноническом порядке (категории → алфавит, ADR-0010) — сделано 2026-11-22: создаёт отсутствующие теги, пишет историю только при изменении, пересчитывает счётчики, шлёт `PostTagsUpdated`; подключено в загрузку (оба `ProcessUploaded*Job`) и правку поста (`UpdatePostAction`)
- [x] `ApproveTagAliasAction`, `ApproveTagImplicationAction` — модерация — сделано 2026-11-22: снимают `is_pending`, запускают джобы (`ApplyTagAliasJob`, `ApplyTagImplicationJob`), повторное одобрение → 422
- [x] Применение алиаса → job переименования во всех постах + уведомление — `ApplyTagAliasJob` (пакетами, идемпотентно, удаляет опустевший источник-тег); уведомление — flash при одобрении (согласовано 2026-11-22)
- [x] `MassEditTagsAction` — job с прогрессом (через `job_tasks`) — сделано 2026-11-22: пакетами по 200 через `UpdatePostTagsAction` (история/счётчики/канон сохраняются); `MassEditTagsJob` пишет прогресс 0..100 и `completed`, при ошибке — `failed` + сообщение

#### 6.3. Заметки (расширяемая модель)
- [x] `app/Services/Notes/GeometryService.php` — сделано 2026-11-22:
  - `validate(array $geometry, string $type): bool` — реализовано как `isValid()` (та же логика нормализации; формальная проверка — `App\Rules\NoteGeometry`)
  - `normalize(array $geometry, string $type): array` — координаты 0..1, обрезка по краям, округление до 6 знаков; нулевая площадь прямоугольника — ошибка
  - Типы: `rectangle`, `point`, `polygon`, `link` — все четыре поддерживаются
- [x] `app/Actions/Notes/SaveNoteAction.php` — сохранение + `note_versions` + broadcast — сделано 2026-11-22: создание (version 1) и обновление (version + 1), снимок geometry+body+автор в `note_versions`, `NoteUpdated` в `post.{ulid}`
- [x] Svelte `NoteEditor.svelte` — рисование прямоугольника поверх поста — добавлено 2026-11-22: рамка мышью/пальцем на превью поста (`pointer`-события, `touch-none`), координаты подставляются в поля; числовой ввод сохранён
- [x] Svelte `NoteOverlay.svelte` — рендер всех заметок — уже был (прямоугольники, точки, полигоны, ссылки), используется на странице поста
- [x] Опционально: GIN-индекс на `geometry` (`jsonb_path_ops`) — не внедрялся: поиска по координатам в ТЗ нет; вернуться в Фазе 10, если понадобится

#### 6.4. Художники
- [x] `app/Actions/Artists/MergeArtistsAction.php` — слияние — сделано 2026-11-22: ссылки переносятся (дубли по `normalized_url` удаляются), алиасы/группы переподчиняются, `moderation_actions` (`artist_merge`), источник удаляется; слияние с самим собой → 422
- [x] `app/Services/Artists/UrlNormalizerService.php` — нормализация pixiv/twitter/danbooru URL — сделано 2026-11-22: нижний регистр схемы/хоста, срез `www.`, слэша, `#fragment` и трекинг-параметров, сортировка query
- [x] Observer на `ArtistUrl` — автонормализация — `ArtistUrlObserver` через `#[ObservedBy]`: `normalized_url` заполняется при каждом сохранении

#### 6.5. Модерация
- [x] `FlagPostAction` — создание `FlaggedPostDetail` + broadcast — сделано 2026-11-22: `PostFlagged` в `moderation.queue`, повторная жалоба того же пользователя отклоняется (422), псевдокод `docs/pseudocode/Moderation/FlagPostAction.md`
- [x] `ResolveFlagAction` — удаление/одобрение + лог — сделано 2026-11-22: транзакция (флаг + `moderation_actions`), `delete_post` → `status = deleted` + `PostStatusChanged`; повторное закрытие — 422; в админке два исхода (решить / удалить пост)
- [x] `BanUserAction` — `Ban` + инвалидация сессий + broadcast — сделано 2026-11-22: активный бан обновляется (не дублируется), `moderation_actions` + `UserBanned` в `user.{id}`, удаление строк `sessions` по `user_id` (при redis-драйвере таблица пуста — страхует middleware `not-banned`); разбан тоже логируется
- [x] `BanIpAction` — сделано 2026-11-22: upsert по `ip_bans.ip_addr` (повторный бан обновляет срок/причину), `moderation_actions` (`ip_ban`), правило `unique` из запроса убрано осознанно
- [x] `AutoFlagPostJob` — автоправила по количеству жалоб — сделано 2026-11-22: порог `config('moderation.autoflag_threshold')` (по умолчанию 3, согласовано), `status = flagged` + `moderation_actions` (`auto_flag`, actor = null) + `PostStatusChanged`; джоба ставится из `FlagPostAction`

**Приёмка фазы 6:** голосование с ограничениями; применение алиаса тега переименовывает во всех постах; заметки валидируются по типу; модерация логируется. Actions/Services не зависят от `Request`/`Response`. Отклонения от псевдокода задокументированы.

---
