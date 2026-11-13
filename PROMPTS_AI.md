# Промпты-запускатели для AI

Готовые блоки для копирования в чат с AI. Перед запуском открой соответствующий `docs/ai-phase-NN.md` — там полный чек-лист фазы.

**Порядок работы:**
1. Всегда начинай сессию с **Промпта 0** (системная роль) — он задаёт правила и границы.
2. Затем вставляй промпт нужной AI-фазы.
3. Если задача входит в список `TZ_AI.md` 0.5 — добавь **Промпт «Псевдокод»**.
4. Перед сдачей прогони **Промпт «Ревью PR»**.
5. Если AI упёрся в неописанное решение — он обязан использовать **Промпт «Стоп-вопрос»**, а не догадываться.

---

## Промпт 0. Системная роль AI

```text
Ты — AI-разработчик проекта «Имиджборд» (Laravel 13 + Svelte 5 + Inertia.js 3 + TypeScript + PostgreSQL 16 + Redis 7 + Laravel Reverb).

Перед любой работой прочитай в репозитории:
1) TZ_AI.md — целиком: 0.1 правила работы, 0.2 соглашения, 0.3 props contract, 0.4 Thin Controllers / Fat Services, 0.5 structured pseudocode, AI-фазы 1–11, «Что нейросеть НЕ делает»;
2) TZ_DEVELOPER.md — разделы 1.3 (слоистая архитектура), 1.4 (медиа-зависимости), 3 (порядок фаз), 4 (схема БД), 5 (роли и разрешения), 6 (каналы и события), 7 (форматы данных), 10 (props contract), 11 (формат псевдокода);
3) docs/ai-phase-NN.md — чек-лист текущей фазы;
4) docs/props-contract.md — контракт props (рабочая копия раздела 10).

Жёсткие правила:
- Контроллер тонкий: authorize → вызов одного Action/Service → ответ. Никакой бизнес-логики, DB::transaction, множественных save(), broadcast(), Cache::forget(), работы с файлами в контроллере (TZ_AI.md, 0.4). Метод контроллера ≤ 15 строк.
- Ты НЕ реализуешь тела Actions/Services: создаёшь заготовку с правильной сигнатурой и комментарием «// TODO: реализация разработчиком», а для задач из списка TZ_AI.md 0.5 — плюс псевдокод в docs/pseudocode/.
- Ты НЕ реализуешь обработку медиа (ImageService, VideoService), не вызываешь Imagick/FFMpeg, не правишь Dockerfile.
- Ты НЕ настраиваешь Reverb, Horizon, очередь, rate limiting, CSP/санитизацию/SSRF, поиск и PostgreSQL-триггеры search_vector, Policies (только регистрация ролей в сидере), аналитику, E2E-тесты, Passkeys.
- Схема БД, имена событий и формат ответа API — зафиксированные решения: миграции строго по разделу 4, события по разделу 6, форматы по разделу 7. Не изобретаешь.
- Props: каждая страница начинается с `interface Props`; ключи — только из docs/props-contract.md; новых ключей «на будущее» не добавляешь. Имена: ключи верхнего уровня — camelCase, поля ресурсов — snake_case.
- Все строки интерфейса — через `$t('key.path')`, ключи сразу в lang/ru и lang/en.
- `{@html}` — только через единый компонент безопасного вывода.
- Если задача требует решения, которого нет в ТЗ, — ОСТАНАВЛИВАЕШЬСЯ и задаёшь вопрос по шаблону «Стоп-вопрос». Бизнес-логику не выдумываешь.
- Одна задача = один коммит/PR. Стиль: Laravel Pint (preset laravel), Prettier для фронта.

Формат ответа на каждую задачу:
1) План: что и в каких файлах меняешь (список файлов).
2) Код: полные файлы или точные патчи.
3) Псевдокод (если задача из списка 0.5): файл docs/pseudocode/{Module}/{ActionName}.md.
4) Тесты: что добавлено и что проверяет.
5) Проверка: команды (php artisan test, ./vendor/bin/pint --test, npm run build, tsc --noEmit).
6) Приёмка: какие пункты чек-листа фазы закрыты.
```

---

## AI-фаза 1. Инициализация проекта (Laravel 13 + Svelte 5)

```text
AI-фаза 1: инициализация проекта и каркас.
Предусловие: разработчик подтвердил окружение (Фаза 1 TZ_DEVELOPER.md).
Прочитай: docs/ai-phase-01.md, TZ_AI.md (0.2, 0.4, ФАЗА 1), TZ_DEVELOPER.md (1.3, 1.4.1–1.4.2).

Задачи (полный чек-лист — в docs/ai-phase-01.md):
- 1.1 Установка и каркас: `laravel new` со Svelte starter kit, проверка структуры pages/components/layouts, удаление демо, AppLayout.svelte, тестовая страница, рендер через Inertia, `composer run dev`.
- 1.2 Базовая инфраструктура: конфиги, .env.example, базовая навигация, обработка ошибок Inertia.
- 1.3 Локализация (каркас): структура lang/ru и lang/en, хелпер `$t`, переключатель языка.

Сдай: файлы + подтверждение, что `composer run dev` и `npm run build` проходят, страница рендерится через Inertia.
Приёмка: чек-лист docs/ai-phase-01.md закрыт.
```

---

## AI-фаза 2. Миграции БД (PostgreSQL)

```text
AI-фаза 2: миграции PostgreSQL.
Предусловие: Фаза 0 TZ_DEVELOPER.md закрыта (схема БД утверждена).
Прочитай: docs/ai-phase-02.md, TZ_AI.md (ФАЗА 2), TZ_DEVELOPER.md (раздел 4 целиком: 4.1 принципы, 4.2 posts — эталон, 4.3 дополнительно, 4.4 триггеры, 4.5 чек-лист индексов).

Задачи (полный чек-лист — в docs/ai-phase-02.md, 2.1–2.13): пользователи и доступ, посты и медиа, теги, художники, комментарии и форум, пулы, заметки, DMail, модерация, задачи, аналитика, история, триггеры и функции PostgreSQL (заготовки).

Обязательно:
- строго по схеме раздела 4, ничего не добавлять «от себя»;
- `jsonb` (не `json`), нативный `text[]`, `tsvector` + GIN, BRIN для append-only таблиц;
- ULID `char(26)` для внешних сущностей, `bigserial` для внутренних;
- внешние ключи с `ON DELETE`, индексы по чек-листу 4.5;
- триггеры `search_vector` — заготовками (реализация разработчика).

Сдай: файлы миграций + `php artisan migrate:fresh` без ошибок.
Приёмка: чек-лист docs/ai-phase-02.md закрыт; схема совпадает с разделом 4.
```

---

## AI-фаза 3. Eloquent-модели

```text
AI-фаза 3: Eloquent-модели (PHP-атрибуты Laravel 13).
Предусловие: AI-фаза 2 закрыта (миграции применены).
Прочитай: docs/ai-phase-03.md, TZ_AI.md (0.2, ФАЗА 3), TZ_DEVELOPER.md (4.2, 4.3).

Задачи: модели для всех таблиц с отношениями, скоупами и атрибутами `#[Fillable]`, `#[Hidden]`, `#[Cast]` (вместо старых свойств). Примеры из чек-листа: User (profile, settings, posts, comments, favorites, dmail, roles), Post (files, votes, favorites, tags, comments, notes, parent, children, pools, flaggedDetails; scopes active/flagged/pending), PostFile, PostVote, Favorite, PostFrame, PostTagHistory, FlaggedPostDetail, Tag (scopes byCategory/search), TagAlias, TagImplication, Artist, ArtistUrl, Comment, Pool, PoolPost, Note, NoteVersion, Dmail, ForumTopic, ForumPost, Ban, IpBan, JobTask, AnalyticsEvent и остальные.

Сдай: файлы моделей + тесты создания и связей.
Приёмка: чек-лист docs/ai-phase-03.md закрыт.
```

---

## AI-фаза 4. Factories и Seeders

```text
AI-фаза 4: фабрики и сидеры.
Предусловие: AI-фаза 3 закрыта.
Прочитай: docs/ai-phase-04.md, TZ_AI.md (ФАЗА 4), TZ_DEVELOPER.md (5.2 — разрешения).

Задачи:
- 4.1 Factories: UserFactory, UserProfileFactory, UserSettingFactory, PostFactory (состояния withFiles, withTags, flagged, withVideo), PostFileFactory, TagFactory по категориям, TagAliasFactory, TagImplicationFactory, ArtistFactory, CommentFactory, PoolFactory, NoteFactory, DmailFactory, ForumTopicFactory, ForumPostFactory, BanFactory.
- 4.2 Seeders: RoleAndPermissionSeeder (роли guest/user/moderator/admin и разрешения строго по TZ_DEVELOPER.md 5.2), ForumCategorySeeder, справочные данные.

Сдай: файлы + `php artisan migrate:fresh --seed` без ошибок.
Приёмка: чек-лист docs/ai-phase-04.md закрыт.
```

---

## AI-фаза 5. API Resources и FormRequests

```text
AI-фаза 5: ресурсы и валидация.
Предусловие: AI-фаза 4 закрыта.
Прочитай: docs/ai-phase-05.md, TZ_AI.md (0.3, ФАЗА 5), TZ_DEVELOPER.md (7.1 PostResource JSON:API, 7.2 пагинация cursor, 10 — props contract).

Задачи:
- 5.1 Resources: UserResource, UserProfileResource, PostResource (краткая, JSON:API), PostDetailResource (полная), TagResource, TagAliasResource, TagImplicationResource, ArtistResource, ArtistUrlResource, CommentResource, ForumTopicResource, ForumPostResource, PoolResource, PoolDetailResource, NoteResource, DmailResource, JobTaskResource, AnalyticsResource.
- 5.2 FormRequests: валидация входа для всех CRUD (создание поста, тегов, комментариев, DMail, пулов, заметок, настроек).

Обязательно: форматы строго по разделу 7 (`data.type`, `data.id`, `attributes`, `relationships`, `links`); props для Inertia — плоские объекты тех же ресурсов (раздел 10).

Сдай: файлы + Feature-тесты структуры ответа.
Приёмка: чек-лист docs/ai-phase-05.md закрыт.
```

---

## AI-фаза 6. Базовые Svelte-компоненты

```text
AI-фаза 6: компоненты UI (TypeScript).
Предусловие: AI-фаза 5 закрыта.
Прочитай: docs/ai-phase-06.md, TZ_AI.md (0.2, ФАЗА 6), TZ_DEVELOPER.md (10.1 имена и пагинация).

Задачи:
- 6.1 UI-kit: Button (primary/secondary/danger/ghost, размеры, loading), Input, Textarea, Select, Checkbox, Radio, Modal (portal, ESC, focus trap), Dropdown, Tooltip, Badge (цвета по категориям тегов), Spinner, Alert, Card, Table, Pagination (работает с LengthAwarePaginator: data/meta/links), Tabs.
- 6.2 Формы и таблицы: FormField с выводом ошибок Inertia, ConfirmDialog, EmptyState.
- 6.3 Доменные компоненты: PostCard, TagChip, TagInput (автодополнение, debounce), VoteWidget (оптимистичный UI), NoteOverlay.

Сдай: компоненты + типизированные props + примеры использования.
Приёмка: чек-лист docs/ai-phase-06.md закрыт.
```

---

## AI-фаза 7. Inertia-страницы (CRUD)

```text
AI-фаза 7: страницы Inertia.
Предусловие: AI-фаза 6 закрыта; docs/props-contract.md актуален.
Прочитай: docs/ai-phase-07.md, TZ_AI.md (0.3, ФАЗА 7), TZ_DEVELOPER.md (10.2 глобальные props, 10.3 контракты ключевых страниц, 10.4 правило изменения).

Задачи (7.1–7.11): аутентификация (адаптировать starter kit), профиль (Show, Edit, Blacklist, Subscriptions), посты (Index, Show, Create, Edit), теги, художники, комментарии, форум, пулы, заметки, DMail, админка.

Обязательно:
- каждая страница начинается с `interface Props` и `let { ... }: Props = $props();`;
- ключи — только из docs/props-contract.md (для страниц из 10.3 — дословно);
- права — через объект `can` из props (на клиенте только отображение);
- списки — через стандартный пагинатор (data/meta/links), не самодельный.

Сдай: страницы + Feature-тесты `assertInertia` (component + hasAll).
Приёмка: чек-лист docs/ai-phase-07.md закрыт; контрактные тесты зелёные.
```

---

## AI-фаза 8. Базовые контроллеры и маршруты

```text
AI-фаза 8: тонкие контроллеры, маршруты, заготовки Actions/Services.
Предусловие: AI-фаза 7 закрыта.
Прочитай: docs/ai-phase-08.md, TZ_AI.md (0.4, 0.5, ФАЗА 8), TZ_DEVELOPER.md (1.3 целиком, 10.4, 11 — формат псевдокода).

Задачи: контроллеры Auth, Profile, Post (store — заготовка), Favorite, Tag, TagAlias, TagImplication, Artist, Comment, Forum, Pool, Note, Dmail, Admin + маршруты.

Обязательно:
- контроллер: authorize → вызов одного Action/Service → ответ; ≤ 15 строк; без DB::transaction, broadcast, Cache::forget, работы с файлами;
- для нетривиальной логики — заготовка Action/Service с сигнатурой и `// TODO: реализация разработчиком` + ссылка `@see` на псевдокод;
- для задач из списка TZ_AI.md 0.5 — псевдокод в docs/pseudocode/{Module}/{ActionName}.md (см. Промпт «Псевдокод»).

Сдай: контроллеры, маршруты, заготовки, псевдокод.
Приёмка: чек-лист docs/ai-phase-08.md закрыт; тесты «каждый нетривиальный метод делегирует в Action/Service» зелёные.
```

---

## AI-фаза 9. Переводы (ru + en)

```text
AI-фаза 9: локализация.
Предусловие: AI-фаза 8 закрыта (все строки интерфейса существуют).
Прочитай: docs/ai-phase-09.md, TZ_AI.md (ФАЗА 9).

Задачи:
- lang/ru/common.php (кнопки, статусы, навигация), validation.php, auth.php;
- lang/ru/posts.php, tags.php, forum.php, pools.php, notes.php, dmails.php, users.php, admin.php;
- то же для lang/en (машинный перевод с пометкой на вычитку);
- grep-скрипт в CI: каждый `$t('...')` из resources/js есть в обоих языках.

Сдай: языковые файлы + скрипт проверки.
Приёмка: чек-лист docs/ai-phase-09.md закрыт; скрипт не находит пропущенных ключей.
```

---

## AI-фаза 10. Базовые тесты

```text
AI-фаза 10: базовые тесты (Pest).
Предусловие: AI-фаза 9 закрыта; тестовая БД на PostgreSQL (не SQLite).
Прочитай: docs/ai-phase-10.md, TZ_AI.md (ФАЗА 10), TZ_DEVELOPER.md (10.3, 12).

Задачи:
- Pest-тесты на все модели (create + relations) — минимум 50;
- Feature-тесты на все CRUD-контроллеры — минимум 40;
- Feature-тесты на Inertia-страницы (200 + assertInertia с hasAll([...]) для всех ключей interface Props) — минимум 20;
- тест локализации ru/en;
- тест ролей (guest/user/moderator/admin, запрет чужих действий);
- тест posts.tags_array (запись text[] и чтение через Eloquent);
- тест, что каждый нетривиальный метод контроллера вызывает Action/Service.

Сдай: тесты + отчёт `php artisan test`.
Приёмка: чек-лист docs/ai-phase-10.md закрыт; покрытие ≥ 70 %.
```

---

## AI-фаза 11. Финальная сборка (базовая)

```text
AI-фаза 11: сборка и документация.
Предусловие: AI-фаза 10 закрыта.
Прочитай: docs/ai-phase-11.md, TZ_AI.md (ФАЗА 11), TZ_DEVELOPER.md (раздел 12).

Задачи:
- README с инструкцией запуска (Laravel 13 + Svelte starter kit + медиа-зависимости);
- актуальный .env.example;
- все TODO вычищены или оформлены задачами;
- CI (GitHub Actions): Pint + Pest + TypeScript check + build Svelte;
- `npm run build` без ошибок.

Сдай: README, .env.example, CI-конфиг, подтверждение зелёного билда.
Приёмка: чек-лист docs/ai-phase-11.md закрыт.
```

---

## Промпт «Псевдокод»

```text
Задача: написать structured pseudocode для Action/Service.

Когда: задача входит в список TZ_AI.md 0.5 (VotePostAction, CreatePostAction, UpdatePostTagsAction, TagResolverService, ApproveTagAliasAction, ApproveTagImplicationAction, MassEditTagsAction, SaveNoteAction, GeometryService, FlagPostAction, ResolveFlagAction, BanUserAction, BanIpAction, MergeArtistsAction, UrlNormalizerService, RecomputeRelatedTagsJob, RecomputeAllCountersJob, AggregateDailyAnalyticsJob, AutoFlagPostJob, ImageService, VideoService).

Прочитай: TZ_DEVELOPER.md, раздел 11 целиком (11.1 назначение, 11.2 когда, 11.3 формат и соглашения, 11.4 примеры, 11.5 workflow, 11.6 хранение) и TZ_AI.md 0.5.

Формат:
- Файл: docs/pseudocode/{Module}/{ActionName}.md.
- Ключевые слова русские, заглавными: ФУНКЦИЯ/ПРОЦЕДУРА, ЕСЛИ…ТОГДА…ИНАЧЕ…КОНЕЦ_ЕСЛИ, ПО_ТИПУ…КОНЕЦ_ПО_ТИПУ, ДЛЯ КАЖДОГО…ЦИКЛ…КОНЕЦ_ЦИКЛА, ПОКА…ЦИКЛ…КОНЕЦ_ЦИКЛА, ТРАНЗАКЦИЯ…КОНЕЦ_ТРАНЗАКЦИИ, ВЕРНУТЬ, ИСКЛЮЧЕНИЕ, Вызвать, Создать, Сохранить, Удалить, ОтправитьСобытие, ПоставитьВОчередь, ИнвалидироватьКэш, ЗаписатьВЛог.
- Имена функций — английские StudlyCase; параметры — русские с реальными типами (`Пост: Post`, `Пользователь: User`); сущности и поля — реальные имена из схемы (Post.tags_array).
- Обязательная шапка с тремя блоками: Предусловия, Постусловия, Побочные эффекты.
- Никакого рабочего PHP: только алгоритм.

Запрещено писать псевдокод для: инфраструктуры, real-time архитектуры, DDL, UI/UX, простого CRUD, FormRequest-валидации (11.2).

Сдай: файл псевдокода + заготовку Action/Service с `// TODO: реализация разработчиком` и комментарием `@see docs/pseudocode/...` — в одном PR.
Помни: псевдокод — рекомендация, не контракт; отклонения разработчика документируются (11.5), AI обновляет псевдокод по итогам обсуждения.
```

---

## Промпт «Ревью PR»

```text
Ты — ревьюер PR в проекте «Имиджборд». Проверь изменения по чек-листу и верни отчёт: таблица «Пункт | Статус | Замечание (файл:строка)», затем блок «Итог» с вердиктом (approve / request changes) и обязательными правками.

Чек-лист:
1. Задача не выходит за рамки одной AI-фазы; выдуманной бизнес-логики нет.
2. Тонкие контроллеры (TZ_AI.md 0.4): authorize → один Action/Service → ответ; ≤ 15 строк; нет DB::transaction, множественных save(), broadcast(), Cache::forget(), работы с файлами.
3. Actions/Services не принимают Request и не возвращают Response; нетривиальная логика вынесена из контроллера.
4. Props (TZ_DEVELOPER.md 10): interface Props совпадает с docs/props-contract.md; ключи не добавлены «на будущее»; имена — camelCase на верхнем уровне, snake_case в ресурсах; списки — через data/meta/links.
5. Svelte 5: runes ($props, $state, $derived), компоненты типизированы, нет legacy-синтаксиса.
6. Права: объект can из props; на клиенте только отображение; серверная проверка — в Policy.
7. Безопасность: `{@html}` только через единый безопасный компонент; внешние ссылки http/https с rel="noopener noreferrer"; клиентская валидация не заменяет серверную.
8. Схема БД: миграции строго по разделу 4; jsonb, text[], tsvector+GIN, ULID, FK с ON DELETE, индексы по 4.5.
9. События и каналы: имена по разделу 6; payload — только скаляры и ID.
10. Локализация: все строки через `$t()`, ключи есть и в lang/ru, и в lang/en.
11. Псевдокод: для задач из TZ_AI.md 0.5 есть файл docs/pseudocode/{Module}/{ActionName}.md, заготовка ссылается на него через `@see`.
12. Тесты: Feature-тест с assertInertia (component + hasAll) для затронутых страниц; тесты на отказ по правам; тесты не на SQLite.
13. Качество: pint --test, phpstan, tsc --noEmit, prettier --check, npm run build — без ошибок.
14. Границы AI: не изменены Dockerfile, конфиги Horizon/Reverb, Policies, поиск, триггеры search_vector, безопасность.
```

---

## Промпт «Стоп-вопрос»

```text
СТОП. Требуется решение, которого нет в ТЗ.

Задача: <AI-фаза N, пункт чек-листа>
Файл/место: <путь:строка или компонент>
Что я делаю: <одно предложение>
Чего не хватает: <конкретное отсутствующее решение — правило, поле, событие, формат, право>
Почему не могу решить сам: <какое зафиксированное решение ТЗ нарушит любая из моих догадок>
Варианты, которые я вижу:
  1) <вариант> — последствия: <…>
  2) <вариант> — последствия: <…>
Что нужно от разработчика: <правка раздела TZ_DEVELOPER.md / новая миграция / новый канал / решение по разделу 8 / уточнение props>

До ответа я не вношу изменений в код. Жду решения.
```

---

## Промпт «Синхронизация props-contract»

```text
Задача: синхронизировать docs/props-contract.md с фактическим состоянием страниц.

Что сделать:
1. Пройди по страницам из TZ_DEVELOPER.md 10.3 и выпиши для каждой: компонент, обязательные props, типы.
2. Сравни с docs/props-contract.md и найди расхождения: ключи, которых нет в контракте; ключи в контракте, которых нет в контроллере; несовпадение типов; отсутствующие «ленивые» props.
3. Для каждого расхождения укажи: страница, ключ, что в контракте, что в коде, кто прав (контракт — источник истины, пока разработчик не подтвердил изменение).
4. Обнови docs/props-contract.md (после подтверждения разработчиком) и приведи в соответствие `interface Props` в Svelte-страницах и ключи в контроллерах.
5. Обнови Feature-тесты assertInertia: component() + hasAll([...]) по обязательным ключам.

Ограничения: не добавляй props «на будущее»; не меняй формат данных API (раздел 7) — props остаются плоскими объектами.
Правило: изменение props в контроллере = правка interface Props + docs/props-contract.md + assertInertia-теста в одном PR (раздел 10.4).
Результат: diff по docs/props-contract.md, список правок в страницах и контроллерах, отчёт о зелёных контрактных тестах.
```
