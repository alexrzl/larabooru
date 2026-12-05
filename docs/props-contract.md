# Контракт Inertia props

**Статус:** утверждён на Фазе 0 · **Источник:** [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 10 (Inertia props contract).
**Рабочая копия:** при расхождении прав мастер-документ. Обновляется тем же PR, что и `interface Props` + `assertInertia`-тест (раздел 10.4).

> Единый источник правды для props, передаваемых из контроллеров в Svelte-страницы.
> Фиксируется на Фазе 0 в файле `docs/props-contract.md`. Обновляется при изменении props в контроллере.

### 10.1. Общие правила

1. **Props — обычные `JsonResource`** (не JSON:API). Переиспользуются между Inertia и API v1.
2. **`interface Props`** в каждой Svelte-странице — с типами из контракта.
3. **Объект `can`** передаётся на каждой странице, где есть действия пользователя. Вычисляется через `Gate::allows()` на сервере — на клиенте только отображение.
4. **Глобальные props** (`auth`, `flash`, `locale`, `translations`, `analytics`) — через `HandleInertiaRequests`, не дублируются в контроллерах.
5. **Пагинация** — через стандартный `LengthAwarePaginator` или `CursorPaginator`; сериализуется в `data` / `meta` / `links`.
6. **Изменение props в контроллере** — обязательное обновление `interface Props` и feature-теста `assertInertia`. Без этого PR не проходит ревью.

### 10.2. Глобальные props (`HandleInertiaRequests`)

```typescript
interface GlobalProps {
  auth: {
    user: {
      id: number;
      name: string;
      handle: string;           // публичный идентификатор (ADR-0023)
      email: string;
      avatar: string | null;    // avatar_path из user_profiles
      permissions: string[];    // из spatie
      roles: string[];          // user | moderator | admin
    } | null;
  };
  flash: {
    success?: string;
    error?: string;
    info?: string;
  };
  locale: string;
  version: string;            // APP_VERSION (git sha/тег) — подвал и /health, D3
  translations: Record<string, string>;
  analytics: {
    enabled: boolean;         // config('analytics.external.enabled') && app()->isProduction()
    provider: string;         // plausible | umami
    url: string;              // адрес внешнего скрипта из конфига оператора
    domain: string;           // домен сайта для провайдера (website id у Umami)
    integrity: string;        // SRI-хэш скрипта (С15); '' — подключать без SRI
    allowed_hosts: string[];  // allowlist хостов скрипта (С15); [] — хост не проверяется
  };
}
```

### 10.3. Контракты ключевых страниц

#### `Home`

```typescript
interface Props {
  counters: {
    posts: number; // изображений в постах (active + видимые зрителю)
    tags: number;
    comments: number;
    users: number;
    hidden: number | null; // `null` у не-стаффа
  };
  // Волна 12 (2026-12-04): очередь модерации — только стаффу, иначе `null`.
  queue: { pending: number; flagged: number; total: number } | null;
  can: { upload: boolean };
}
```

> `Home` рендерится только в режиме `home_mode=counter`; в `latest` главная отдаёт
> `Posts/Index`. `queue` — два `COUNT` по `posts.status`:
> `pending` + `flagged`, без `deleted` (он остаётся в `counters.hidden`). Баннер
> `[data-slot="home-queue-banner"]` рисуется при `queue.total > 0` и ведёт на
> `/admin/flagged`; гость и обычный пользователь получают `null`.

#### `Posts/Index`

```typescript
interface Props {
  posts: {
    data: PostResource[];
    meta: {
      current_page: number;
      last_page: number;
      per_page: number;
      total: number;
    };
    links: { url: string | null; label: string; active: boolean }[];
  };
  filters: {
    tags: string;
    rating: string | null;
    sort: 'newest' | 'score' | 'favorites';
  };
  relatedTags: TagResource[];
  can: {
    create_post: boolean;
  };
}
```

**`PostResource` (краткий, для сетки):** `id`, `ulid`, `preview_url`, `sample_url`, `width`, `height`, `rating`, `score`, `tags` (string[]), `is_favorited` (bool), `file_ext` (для определения видео/картинки).

#### `Posts/Show`

```typescript
interface Props {
  post: PostDetailResource;
  // B1 (2026-11-29): первая страница комментариев — 50 корней + их ответы.
  comments: CommentResource[];
  commentsMeta: { total: number; has_more: boolean; next_cursor: string | null };
  notes: NoteResource[];
  relatedPosts: PostResource[];
  tagHistory: PostTagHistoryResource[];
  // Волна 9 (2026-12-02): полоса пула и родственные посты.
  pool: RailPool | null;
  pools: RailPoolChip[];
  kinship: RailKinship | null;
  can: {
    edit: boolean;
    delete: boolean;
    vote: boolean;
    favorite: boolean;
    flag: boolean;
    comment: boolean;
    add_note: boolean;
    /** Стафф и у поста есть дети: «Передать детей» (волна 24). */
    transfer_children: boolean;
  };
}
```

> **Пагинация комментариев (2026-11-29, B1).** `comments` — только первая страница: 50 **корневых** комментариев и все их ответы (пагинация по корням, чтобы ответ не остался без родителя на границе). Остальное догружается `GET /posts/{post:ulid}/comments?cursor=…` — публичный JSON `{ data: CommentResource[], meta: { total, has_more, next_cursor } }`; страница дописывает элементы, не теряя прокрутку и WS-комментарии. В API (`/api/v1/posts/{post}/comments`) — `cursorPaginate` с `meta`/`links`.

> **Полоса пула (2026-12-02, волна 9).** `pool` — выбранный пул с окном ±12 вокруг текущего поста: `{ ulid, name, position (1-based среди видимых), total (видимых), posts: [{ id, ulid, preview_url, rating, is_current }], prev/next: { id, ulid } | null }`. `pools` — все доступные пулы поста для чипов: `{ ulid, name }[]`. `kinship` — `{ parent: RailThumb | null, children: RailThumb[], children_total, siblings_count } | null`. `pool`/`kinship` равны `null`, если поста нет в пуле / у него нет родства. Видимость — та же, что у страницы пула (`Post::visibleTo()`: гостю только `safe` и `active`, приватные посты исключены; стаффу — всё); приватные пулы отсекает `PoolPolicy::view`. Выбор пула — `?pool={ulid}`. Шаблоны и правила — `docs/design/pools/SPEC.md`.

**`PostDetailResource`:** все поля `PostResource` + `source`, `file_size`, `md5`, `parent_id`, `has_children`, `favorites_count`, **`downloads_count`** (ADR-0025, волна 14: одно число на пост, растёт только на явное «Скачать» — `?download=1`), `my_vote` (1 | -1 | 0 — голос текущего пользователя, AI-Фаза 6.1), `files: { original, preview, sample, frames }`, `tags` с категориями, `created_at`, `user` (краткий `UserResource`).

#### `Tags/Index`

```typescript
interface Props {
  tags: {
    data: TagResource[];
    meta: PaginationMeta;
    links: PaginationLinks;
  };
  categories: { value: string; label: string }[];
  filters: {
    search: string;
    category: string | null;
    sort: 'name' | 'post_count';
    // «Показать удалённые»: true только стаффу и только при ?trashed=1
    trashed: boolean;
  };
  can: {
    // create/update тегов (модератор/админ)
    manage_tags: boolean;
    // цвета категорий — только админ
    manage_colors?: boolean;
    // история, отключение и мягкое удаление (модератор/админ)
    manage_history?: boolean;
  };
  // Цвета групп тегов (shared prop из HandleInertiaRequests)
  tagColors?: Record<string, string>;
}
```

**`TagResource`:** `id`, `name`, `slug`, `category`, `post_count`, `safe_post_count`, `is_ambiguous`, `is_disabled`, `is_protected`, `trashed` (мягко удалён; список стаффа с `?trashed=1`), `cached_related` (только с `?include=related` или `?with_related=1`).

> **Массовые операции (волна 15, 2026-12-05).** `PATCH /tags/bulk` принимает `ids[]` (≤ 60 — текущая страница), `action` (`category` / `disable` / `enable` / `delete` / `restore`) и `category` для `category`. Защищённые теги отклоняют всю пачку (422 `ids`); история — отдельная запись на каждый тег. Новых props нет: выделение живёт на клиенте, `is_protected`/`is_disabled` уже отдаются в `TagResource`.

#### `Pools/Show`

```typescript
interface Props {
  pool: PoolDetailResource;
  posts: (PostResource & {
    /** Дочерние посты, которые входят в этот же пул (волна 23). */
    children_in_pool: { id: number; ulid: string }[];
    /** У поста есть родитель (волна 25: бейдж «вариант»). */
    is_variant: boolean;
    /** ULID видимого родителя или null (скрытого не раскрываем). */
    parent_ulid: string | null;
    /** Родитель входит в этот же пул. */
    parent_in_pool: boolean;
  })[];
  can: {
    update: boolean;
    delete: boolean;
    add_post: boolean;
    /** Стафф: можно назначить нового родителя при удалении из пула. */
    reparent: boolean;
  };
}
```

**`PoolDetailResource`:** `ulid`, `name`, `description`, `post_count`, `is_public`, `creator` (краткий `UserResource`), `created_at`.

#### `Forum/TopicShow`

```typescript
interface Props {
  topic: ForumTopicResource;
  posts: ForumPostResource[];
  can: {
    reply: boolean;
    lock: boolean;
    sticky: boolean;
    moderate: boolean;
    update: boolean;   // добавлено 2026-11-19 (AI-Фаза 7.7): ссылка на правку темы
  };
}
```

#### `Admin/Flagged/Index`

```typescript
interface Props {
  flaggedPosts: {
    data: FlaggedPostResource[];
    meta: PaginationMeta;
    links: PaginationLinks;
  };
  stats: {
    total_pending: number;
    resolved_today: number;
  };
  can: {
    resolve: boolean;
  };
}
```

**`FlaggedPostResource`:** `id`, `post_ulid`, `post_url` (готовая ссылка по правилу гибридного адреса, D-1), `post_preview` (URL превью), `reason`, `reporter` (имя), `created_at`, `is_resolved` (+ `resolved_at`; ссылки на пост — attributes для страницы, в API — relationship `post`).

#### `Admin/Jobs/Index`, `Admin/Analytics/Dashboard`, `Admin/Settings/Index` (AI-Фаза 7.11, 2026-11-21)

```typescript
interface AdminJobsIndexProps {
  jobs: { data: JobTaskResource[]; meta: PaginationMeta; links: PaginationLinks };
  filters: { status: string };
  statuses: string[];            // значения из данных (`distinct status`)
  can: { retry: boolean; cancel: boolean };   // кнопок пока нет — Фаза 6/8
}

interface AdminAnalyticsDashboardProps {
  period: { days: number; from: string; to: string };       // ISO-даты, days ≤ analytics.dashboard.max_days
  series: {
    date: string;                                           // по одному элементу на день периода
    posts: number; views: number; comments: number; users: number; searches: number;
  }[];
  totals: {
    posts: number; users: number; comments: number; tags: number;   // всего в системе
    period_posts: number; period_views: number; period_comments: number;   // суммы за период
    period_users: number; period_searches: number;
  };
  topTags: { name: string; category: string; post_count: number }[];       // топ-20 (analytics.dashboard.top_tags)
  topPosts: { id: number; ulid: string; url: string; score: number; rating: string; preview: string | null; created_at: string | null }[];  // топ-10 по score; url — по правилу D-1
}

interface AdminSettingsIndexProps {
  settings: {
    per_page: number;
    default_image_size: string;   // sample | preview | original
    show_samples: boolean;
    hide_ads: boolean;
    receive_dmails: boolean;
    comment_filter: string | null;
  };
  platform: { app_name: string; image_limit: string; video_limit: string; queue: string; broadcast: string };
  can: { update: boolean };
}
```

> **Доступ D4:** жалобы — `moderation.view.queue` / `moderation.resolve`; задачи очереди — `jobs.view` **и** стафф-роль (право есть и у обычных пользователей для своих задач); аналитика — `analytics.view`; настройки — `settings.update`.
> **Real-time:** `admin/flagged` подписан на `moderation.queue` (`PostFlagged`), `admin/jobs` — на `admin.dashboard` (`JobFailed`) → `router.reload({only: …})`. Продюсер `PostFlagged` — Фаза 6; `JobFailed` уже отправляет `JobFailureReporter`.
> **Настройки:** страница правит `user_settings` текущего пользователя (личные настройки) и показывает платформенную информацию read-only; настройки сайта — Фаза 12.

> Полный список страниц и их props — в `docs/props-contract.md`. Для страниц, не покрытых контрактом на Фазе 0, props определяются по образцу `*Resource` (Фаза 5 AI-ТЗ) и фиксируются в контракте по мере готовности.

#### ~~`Posts/Create`~~ (модалка с 2026-11-26)

> **Модалки (2026-11-26).** `GET /posts/create` редиректит на `/posts?modal=create`;
> форма загрузки — `PostUploadModal` на `Posts/Index`, использует уже существующие
> props `limits` и `extensions` (добавлены в `Posts/Index`).

```typescript
interface Props {
  limits: {
    image: string;   // человекочитаемый лимит, напр. "50M"
    video: string;   // напр. "500M"
  };
  extensions: {
    image: string[]; // jpg, jpeg, png, gif, webp, avif, heic
    video: string[]; // webm, mp4
  };
}
```

#### ~~`Posts/Edit`~~ (модалка с 2026-11-26)

> `GET /posts/{ulid}/edit` редиректит на `/posts/{ulid}?modal=edit`; форма
> редактирования — `PostEditModal` на `Posts/Show` (props `post` и `can` уже есть).

```typescript
interface Props {
  post: PostDetailResource;   // без обёртки `data`
  can: {
    edit: boolean;
    delete: boolean;
    vote: boolean;
    favorite: boolean;
    flag: boolean;
    comment: boolean;
    add_note: boolean;
    /** Стафф и у поста есть дети: «Передать детей» (волна 24). */
    transfer_children: boolean;
  };
}
```

#### `Posts/Favorites` (добавлена AI-Фазой 7.3, 2026-11-19)

```typescript
interface Props {
  posts: {
    data: PostResource[];
    meta: { current_page: number; last_page: number; per_page: number; total: number };
    links: { url: string | null; label: string; active: boolean }[];
  };
  can: { create_post: boolean };
}
```

> **Форма пагинации (уточнение 2026-11-19).** Контракт `data` + `meta{current_page,last_page,per_page,total}` + `links[{url,label,active}]` отличается от стандартного ответа Laravel-ресурса (`links` — объект `{first,last,prev,next}`, массив ссылок — в `meta.links`). Форма собирается `App\Support\Inertia\PaginationProps::wrap()`; страницы рендерят ссылки через `ui/PaginationLinks.svelte` (курсорная `ui/Pagination.svelte` — для API v1, ADR-0009).
>
> **`CommentResource.author` (уточнение 2026-11-19).** Для Inertia-страниц ресурс отдаёт краткую подпись автора `author: {id, name}` — как `post_id` дублирует relationship `post`; в API полные данные автора по-прежнему через `?include=user`.
>
> **Автор в live-событиях (уточнение 2026-11-25, Н15 ревью 2026-11-23).** События публичных каналов `CommentPosted` и `ForumReplyPosted` отдают автора как `{handle, name}` без внутреннего `id` (ADR-0021 п. 8, 10): `posts/Show.svelte` и `forum/Show.svelte` добавляют такие элементы в локальный список, поэтому `CommentItem.author` в `types/comment.ts` допускает отсутствие `id` и наличие `handle`. Форма `CommentResource` для Inertia-props не менялась.
>
> **Гибридный адрес поста (уточнение 2026-11-29, решение D-1).** У **публичного активного** поста канонический адрес — числовой `id` (`/posts/42`); у остальных (`unlisted`, `private`, `flagged`, `pending`) — **только ULID** (`/posts/{ulid}`). Числовой id непубличного поста маршрут **не резолвит** (404, без раскрытия существования). Правило живёт в одном месте: `App\Support\Posts\PostUrl` (PHP) и `resources/js/lib/post-url.ts` (TS, `postPath`/`postAbsoluteUrl`).
>
> Поэтому ссылки на пост со страниц модерации берутся из готового `post_url` в `CommentResource`/`NoteResource`/`FlaggedPostResource` (а не собираются из `post_ulid`/`post_id` на клиенте). `post_ulid` остаётся для live-событий (`CommentPosted`) и старого API. Поле `post_url` отдаётся, только когда связь `post` загружена; в API полные данные — через `?include=post`. `rel=canonical` ставится только на странице публичного активного поста, у остальных — `meta robots=noindex`.
#### `Tags/Show`, `Tags/Aliases`, `Tags/Implications` (добавлены AI-Фазой 7.4, 2026-11-19)

> **Модалки (2026-11-26).** `Tags/Edit` больше не страница: `GET /tags/{slug}/edit` редиректит на
> `/tags/{slug}?modal=edit`. В `Tags/Show` добавлен prop `categories` (для селекта категории в модалке).

```typescript
interface TagsShowProps {
  tag: TagResource;
  posts: PostResource[];                    // до 24 последних по тегу
  aliases: TagAliasResource[];              // алиасы, чья цель — этот тег
  implications: TagImplicationResource[];   // где тег — predicate или consequent
  relatedTags: TagResource[];
  can: { edit: boolean; manage_tags: boolean };
}

interface TagsEditProps {
  tag: TagResource;
  categories: { value: string; label: string }[];
  can: { edit: boolean };
}

interface TagsAliasesProps {
  aliases: { data: TagAliasResource[]; meta: PaginationMeta; links: PaginationLinks };
  tagOptions: { id: number; name: string }[];  // топ-200 по числу постов (справочник формы)
  can: { create: boolean; approve: boolean };
}

interface TagsImplicationsProps {
  implications: { data: TagImplicationResource[]; meta: PaginationMeta; links: PaginationLinks };
  tagOptions: { id: number; name: string }[];
  can: { create: boolean; approve: boolean };
}
```

> `TagAliasResource`: `id, name, alias_id, alias_name, is_pending, reason, created_at`.
> `TagImplicationResource` + **`predicate_name` / `consequent_name`** (уточнение 2026-11-19, по образцу `alias_name`): в API полные данные — через relationships `predicate`/`consequent`.
> Страницы алиасов/импликаций доступны любому авторизованному (предложить может каждый), `can.approve` — по праву `tags.alias.approve` / `tags.implication.approve`.

#### `Artists/Index`, `Artists/Show` (добавлены AI-Фазой 7.5, 2026-11-19)

> **Модалки (2026-11-26).** `GET /artists/create` → `/artists?modal=create`, `GET /artists/{ulid}/edit` →
> `/artists/{ulid}?modal=edit`; `Artists/Show` уже содержит `artist`, `urls`, `can` — модалке больше ничего не нужно.

```typescript
interface ArtistsIndexProps {
  artists: { data: ArtistResource[]; meta: PaginationMeta; links: PaginationLinks };
  filters: { search: string };
  can: { create: boolean };
}

interface ArtistsShowProps {
  artist: ArtistResource;      // ulid, name, alias_name, group_name, created_at
  urls: ArtistUrlResource[];   // id, artist_id, url, normalized_url
  posts: PostResource[];       // до 24 последних по одноимённому тегу категории artist
  can: { edit: boolean };
}

interface ArtistsEditProps {
  artist: ArtistResource;
  urls: ArtistUrlResource[];
  can: { edit: boolean };
}
```

> Связь «художник → посты» в этой модели идёт через **тег с тем же именем** (категория `artist`): `artists` хранит реестр и ссылки, `posts` связаны с тегами. Форма правки меняет `name` и список `urls`; редактирование `alias_id`/`group_id` и слияние — отдельный шаг Фазы 6 (`MergeArtistsAction`).

#### `Forum/Index`, `Pools/Index`, `Comments/Index`, `Notes/Index` (добавлены AI-Фазой 7.6–7.9, 2026-11-19)

> **Модалки (2026-11-26).** `GET /forum/create` → `/forum?modal=create`, `GET /forum/{ulid}/edit` →
> `/forum/{ulid}?modal=edit`; форма ответа осталась встроенной на странице темы. Так же переведены
> `GET /dmails/create` → `/dmails?modal=create`, `GET /admin/bans/create` → `/admin/bans?modal=create`,
> `GET /admin/ip-bans/create` → `/admin/ip-bans?modal=create`.

> **Модальные формы (согласовано 2026-11-26).** `Pools/Create` и `Pools/Edit` больше не отдельные страницы:
> `GET /pools/create` редиректит на `/pools?modal=create`, `GET /pools/{ulid}/edit` — на
> `/pools/{ulid}?modal=edit`. Модалки используют props уже открытой страницы (`Pools/Index` / `Pools/Show`),
> новых обязательных props нет; после сохранения сервер редиректит без `modal`, окно закрывается само.

```typescript
interface ForumIndexProps {
  topics: { data: ForumTopicResource[]; meta: PaginationMeta; links: PaginationLinks };
  can: { create: boolean };
}

interface ForumCreateProps { /* статических props нет */ }

interface ForumEditProps {
  topic: ForumTopicResource;
  can: { update: boolean; moderate: boolean };  // sticky/lock — только модерация
}

interface PoolsIndexProps {
  pools: { data: PoolResource[]; meta: PaginationMeta; links: PaginationLinks };
  can: { create: boolean };
}

interface PoolCreateProps { /* статических props нет */ }

interface PoolEditProps {
  pool: PoolResource;
  can: { update: boolean; delete: boolean };
}

interface CommentsIndexProps {
  comments: { data: CommentResource[]; meta: PaginationMeta; links: PaginationLinks };
  can: { moderate: boolean };
}

interface NotesIndexProps {
  notes: { data: NoteResource[]; meta: PaginationMeta; links: PaginationLinks };
  can: { moderate: boolean };
}
```

> **`creator_name` в `ForumTopicResource` / `ForumPostResource` / `PoolResource`** (уточнение 2026-11-19, по образцу `alias_name`): краткая подпись автора для списков; в API полные данные — через relationship `creator` (у `Pool` добавлен псевдоним `creator()` к `user()`).
> **Форум:** тема создаётся с первым сообщением (`StoreForumTopicRequest` требует `title` + `body`), поэтому `response_count` учитывает все сообщения темы. Правка темы шлёт `is_sticky`/`is_locked` только при праве `forum.moderate`.
> **Пулы:** `post_id` в форме добавления принимает и внутренний id, и ULID.

#### `Profile/*` и `Dmails/*` (добавлены AI-Фазой 7.2/7.10, 2026-11-21)

```typescript
interface ProfileShowProps {
  user: {
    id: number;
    name: string;
    handle: string;   // ADR-0023
    email: string;
    avatar: string | null;
    bio: string | null;
    roles: string[];
    created_at: string | null;
  };
  stats: { posts: number; favorites: number; comments: number };
  can: { update: boolean };
}

interface ProfileEditProps {
  profile: { avatar: string | null; bio: string | null };
  user: { id: number; name: string; handle: string; email: string };
  can: { update: boolean };
}

interface ProfileBlacklistProps {
  tags: string[];              // `user_blacklisted_tags.tags` — text[]
  can: { update: boolean };
}

interface ProfileSubscriptionsProps {
  subscriptions: {
    id: number;
    name: string;
    tag_query: string;
    is_visible_on_profile: boolean;
  }[];
  can: { update: boolean };
}

interface DmailsIndexProps {
  threads: { data: DmailThreadResource[]; meta: PaginationMeta; links: PaginationLinks };
  unread: Record<string, number>;   // ключ — ULID треда
  unreadTotal: number;              // всего непрочитанных (синхронизирует счётчик уведомлений)
  can: { create: boolean };
}

interface DmailsShowProps {
  thread: { id: number; subject: string; created_at: string | null };
  messages: DmailResource[];
  can: { reply: boolean };
}

interface DmailsCreateProps { /* статических props нет */ }
```

> **Получатель DMail выбирается из списка с фильтром** (`components/users/UserPicker.svelte` → `GET /users/search?q=`): ручной ввод ID убран. Поиск ищет **префикс по `handle`** и подстроку по `name` (выдача — `id`, `handle`, `name`), исключает самого пользователя и тех, кто отключил приём писем (`user_settings.receive_dmails = false`); запрос короче двух символов возвращает пусто. Если единственное совпадение — сам пользователь, эндпоинт отдаёт `self_matched: true`, и UI пишет «Это вы — себе отправить нельзя». Значение формы — внутренний `id`.
>
> **Уведомления при отправке (2026-11-21):** успех — `flash.success` = «Сообщение отправлено» (`common.dmail_sent`, тост через `svelte-sonner`); отправка самому себе и получателю с `receive_dmails = false` — `flash.error` (`common.dmail_self` / `common.dmail_recipient_off`), письмо не создаётся. Открытие треда помечает письма адресата прочитанными (`has_seen = true`), `unreadTotal` на `/dmails` синхронизирует клиентский счётчик `dmailCount` (бейдж в навигации — батч D).

> **Маршруты профиля — `account.*`**, хотя URL остаются `/profile`, `/profile/edit`, `/profile/blacklist`, `/profile/subscriptions`: имена `profile.edit/update/destroy` уже заняты настройками starter kit (`routes/settings.php`, `/settings/profile`). Дубли имён ломали Wayfinder (`Duplicated export 'edit'`) и роняли сборку.
> **`avatar` — готовый URL** (`/media/avatars/{md5}.{ext}`), а не путь из `user_profiles`: страницы получают его через `MediaUrl::forPath()`. Загрузка аватара работает (файл кладётся как есть, старый удаляется); **ресайз/конвертация — Фаза 6 (медиа)**.
> **`DmailResource.from_name`** (уточнение 2026-11-21, по образцу `creator_name`); `DmailThreadResource` не отдаёт последнее сообщение — список показывает тему, дату и число непрочитанных.

#### `Notifications/Index` (добавлена волной 7, 2026-12-01)

```typescript
interface NotificationsIndexProps {
  notifications: {
    data: NotificationResource[];
    meta: PaginationMeta;
    links: PaginationLinks;
  };
  filters: { filter: 'all' | 'unread' };
  unread: number;   // всего непрочитанных — бейдж в шапке и кнопка «Прочитать все»
}
```

**`NotificationResource` (Inertia-props):** `id` (UUID уведомления), `data` (payload из `toArray()`:
`type` — `comment_reply` | `forum_reply`, `author {handle, name}`, `excerpt`, `url`), `read_at`,
`created_at`. Форма намеренно совпадает с элементами shared-prop `notifications` (колокольчик),
отдельного атрибута `type` нет — тип живёт в `data.type`, чтобы не путать его с JSON:API-типом
ресурса (`notifications`).

> **Страница уведомлений (2026-12-01).** `/notifications` — под `auth` + `verified`; 20 на страницу,
> `?filter=unread` оставляет только непрочитанные, `?page=` — пагинация (`withQueryString` сохраняет
> фильтр). Отметка «прочитано» — `POST /notifications/{id}/read`, «прочитать все» —
> `POST /notifications/read-all` (оба существовали для колокольчика). Колокольчик получил подвал
> «Все уведомления»; тип уведомления в списке и в колокольчике подписывается по `data.type`
> (`common.notification_comment_reply` / `common.notification_forum_reply`).

#### `Admin/*` (добавлены AI-Фазой 7.11, 2026-11-21)

```typescript
interface AdminUsersIndexProps {
  users: { data: AdminUserResource[]; meta: PaginationMeta; links: PaginationLinks };
  filters: { search: string };
  can: { ban: boolean; update_role: boolean };
}

interface AdminUsersShowProps {
  user: AdminUserResource;      // + bio, roles, is_banned, banned_until, avatar
  bans: BanResource[];
  roles: string[];              // доступные роли: user | moderator | admin
  can: { ban: boolean; update_role: boolean };
}

interface AdminBansIndexProps {
  bans: { data: BanResource[]; meta: PaginationMeta; links: PaginationLinks };
  can: { ban: boolean };
}

interface AdminBansCreateProps { /* статических props нет: получателя выбирает UserPicker */ }

interface AdminIpBansIndexProps {
  bans: { data: IpBanResource[]; meta: PaginationMeta; links: PaginationLinks };
  can: { ban: boolean };
}

interface AdminIpBansCreateProps { /* статических props нет */ }
```

> **Доступ:** страницы пользователей — право `users.view`, баны и IP-баны — `users.ban`, смена роли — `users.role.update` (`UserPolicy::updateRole`). Отдельных политик `bans`/`ip_bans` нет, поэтому проверка идёт через `can('users.ban')` в контроллере.
> **Запись:** бан/разбан — прямой insert/delete (тривиальное создание), `moderation_actions` и broadcast `UserBanned` — Фаза 6 (`docs/pseudocode/Moderation/BanUserAction.md`).
> **`BanResource`:** `id, user{id,name,handle}, reason, expires_at, is_active, banned_by_name, created_at`; **`IpBanResource`:** `id, ip_addr, reason, expires_at, is_active, banned_by_name, created_at`.
> **Навигация:** пункты «Пользователи / Баны / IP-баны» и «Модерация» появляются в сайдбаре по правам из `auth.user.permissions` (сейчас без бейджа непрочитанных DMail).

### 10.4. Dashboard (статистика для стаффа)

```ts
interface DashboardProps {
  stats: {
    posts: { total: number; active: number; pending: number; flagged: number; deleted: number };
    comments: { total: number; spam: number };
    users: number;
    flags: number;          // нерассмотренные жалобы (flagged_post_details)
  };
  // Волна 16: график активности по агрегатам аналитики (`dimension = ''`),
  // серия дополнена нулями на каждый день периода.
  activity: {
    days: number;           // dashboard.activity_days (кламп 1..90)
    from: string;           // Y-m-d
    to: string;             // Y-m-d
    series: { date: string; posts: number; views: number; comments: number; users: number }[];
  };
  // Волна 16: очереди и задачи.
  queues: {
    items: { name: string; size: number | null }[];  // null — драйвер бросил исключение (Redis недоступен и т.п.)
    total: number | null;   // сумма известных размеров
    failed: number | null;  // failed_jobs
    tasks: { pending: number; failed: number };      // job_tasks
  };
  can: {
    view_horizon: boolean;  // гейт `viewHorizon` (сейчас роль admin)
  };
}
```

> **Доступ:** только стафф — право `moderation.view.queue` (`DashboardController::index`, решение владельца 2026-11-28: страница остаётся, но не для всех). Гость — редирект на вход, обычный пользователь — 403.
> **Зачем:** заменила заглушку стартер-кита; цифры читаются из БД напрямую (один `group by` по статусам постов), ссылки ведут в `/admin/flagged`, `/admin/jobs`, `/admin/users`, `/admin/analytics`.
> **Волна 16 (2026-12-05):** `stats.queue` удалён — размеры очередей переехали в `queues` (по очередям из `config/dashboard.php`, `failed_jobs`, `job_tasks`); добавлен график активности за `dashboard.activity_days` дней. Horizon по Redis не читается: только ссылка `/horizon` при `can.view_horizon`.

### 10.5. Правило изменения props

При изменении props в контроллере разработчик **обязан**:

- [ ] Обновить `interface Props` в соответствующей Svelte-странице.
- [ ] Обновить/добавить feature-тест `assertInertia` с `hasAll([...])`.
- [ ] Обновить `docs/props-contract.md`, если страница в нём есть.
- [ ] Убедиться, что `tsc --noEmit` проходит без ошибок.

PR без этих изменений не проходит ревью.

---
