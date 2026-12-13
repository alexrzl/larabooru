# План волны 36 — шаг 6.5 ревью (G6): разгрузка `PostController` + ADR слоёв

> Источник: `docs/review-2026-12-12-backend.md`, G6 шага 6.
> Шаг 6.4 закрыт (CI `49118346442`, стенд `7ec0e06`). Это последний пункт шага 6.
> props-контракт (`docs/props-contract.md`) **не меняется** — меняется только
> то, где живёт код, который готовит те же props.

## 1. Что сейчас в `PostController` (405 строк)

| Метод / блок | Ответственность | Куда переехать |
|---|---|---|
| `index()` | фильтры из cookie/URL, запрос, сортировка, пагинация, сайдбар, related tags, лимиты | `PostListFilters`, `PostFeedService` |
| `filters()` (private) | cookie `posts_quick`/`posts_rating`, приоритет URL, белые списки | `PostListFilters` |
| `sorted()`, `paginate()` (private) | порядок и eager load ленты | `PostFeedService` |
| `relatedTags()` (private) | связанные теги по первому тегу | `PostFeedService` |
| `show()` | резолв id/ULID (D-1), policy, eager load, комментарии, полоса, родство, related, история, abilities | `PostResolver`, `PostPageService` |
| `relatedPosts()` (private) | связанные посты по 3 тегам | `RelatedPostsService` |
| `abilities()` (private) | карта `can.*` | `PostPermissions` |
| `store`/`update`/`destroy`/`transferChildren`/`vote`/`unvote`/`flag` | HTTP + `Actions` | остаются адаптерами, без `app()` |
| `create`/`edit` | redirect-хелперы | остаются |

Отдельно: `app(...)` внутри контроллера (`SidebarTagsBuilder`, `CommentThreads`,
`PostSearchService`) — заменить на инъекцию через параметры методов/конструктор.

## 2. Целевые классы

### `App\Services\Posts\PostListFilters`
`fromRequest(Request $request): array{tags: string, rating: ?string, sort: string, period: ?string}`
— вся логика cookie (`posts_quick`, `posts_rating`), приоритет явного URL (включая
«пустой = сброс»), белые списки. Без Eloquent, чистая функция от запроса.

### `App\Services\Posts\PostFeedService`
`page(array $filters, ?User $user): array{tags: list<string>, posts: LengthAwarePaginator}`
— `parseTagList` → `searchByTags`/`active()->listed()` → `guestSafe` → `byPeriod` →
`rating` → `sorted` → `paginate` (eager `user` + `withCardRelations`).
`relatedTags(array $tags): Collection<int, Tag>` — тег для блока «Связанные теги».

### `App\Services\Posts\RelatedPostsService`
`posts(Post $post, ?User $user, int $limit = 12): Collection<int, Post>` — первые
3 тега, `searchByTags`, `guestSafe`, `withCardRelations`, `whereKeyNot`.

### `App\Services\Posts\PostResolver`
`resolve(string $key): ?Post` — гибридный адрес D-1: число → только `listed+active`,
ULID → любой (политику решает вызывающий). Используется `show()` и, по желанию,
`TrackPageView::resolvePost()`.

### `App\Services\Posts\PostPageService`
`props(Post $post, Request $request): array` — возвращает **массив props** для
`posts/Show`: комментарии (`CommentThreads`), полоса и родство (`PostRailService`),
сайдбар (`SidebarTagsBuilder`), заметки, related-посты, история тегов, `can.*`.
Контроллер остаётся HTTP-адаптером: `Inertia::render('posts/Show', $page->props(...))`.

### `App\Services\Posts\PostPermissions`
`for(Post $post, ?User $user): array<string, bool>` — карта `can.*` (edit/delete/vote/
favorite/flag/comment/add_note/transfer_children), одна точка для страницы и API.

### `App\Services\Posts\PostIndexPageService`
`props(Request $request): array` — полная сборка props `posts/Index`. Одна точка
для двух входов: `/posts` (`PostController::index`) и главная в режиме `latest`
(`HomeController`). Раньше главная вызывала метод контроллера напрямую — после
разгрузки это была бы зависимость контроллера от контроллера.

## 3. ADR-0027 «Границы слоёв»

Короткий документ с правилами:

- **Actions** — одна операция записи, транзакция, блокировки, события; принимает
  актора и валидированные данные; не знает про HTTP/Inertia.
- **Services** — читающие модели и переиспользуемая доменная логика (фильтры,
  ленты, страницы, связанные сущности); может ходить в БД, не рендерит HTTP.
- **Repositories** — только кэширующее чтение (`PostRepository`), без бизнес-правил.
- **Support** — чистые хелперы (URL, массивы, медиа-пути, `AfterCommit`).
- **Controllers** — HTTP-адаптеры: FormRequest → Action/Service → Inertia/JSON;
  ни `whereRaw`, ни cookie-парсинга, ни `app()`.
- **Requests** — валидация/нормализация, без записи в БД.
- **Resources** — сериализация; без запросов (кроме явно разрешённого `withCount`).
- **Jobs** — асинхронная операция, идемпотентная, с `#[Timeout]`/`#[Tries]`.
- Направление зависимостей: Controller → Service/Action → Repository/Support;
  Services не зависят от Controllers.

## 4. Порядок работ (батчи)

1. **6.5.1 — лента:** `PostListFilters`, `PostFeedService` (+ related tags),
   `RelatedPostsService`, `PostIndexPageService`; `PostController::index` худеет,
   `HomeController` больше не вызывает контроллер; `app()` убран.
   Тесты: `QuickFilterCookieTest`, `QuickFiltersTest`, `RatingFilterCookieTest`,
   `RatingFilterTest`, `PostPagesTest` (лента), новые unit-тесты фильтров.
2. **6.5.2 — страница поста:** `PostResolver`, `PostPageService`, `PostPermissions`;
   `show()` худеет; `app()` убран.
   Тесты: `PostPagesTest`, `PostRailTest`, `PostNeighborsTest`/`PostAddressTest`,
   `GuestSafePostsTest`.
3. **6.5.3 — ADR-0027** + докблоки классов, чистка неиспользуемых импортов.
   Гейты: полный Pest, PHPStan L7, Pint, `vp check`/Prettier (фронт не меняется).
4. **6.5.4 — не делаем:** владелец выбрал вариант A — один тонкий контроллер.

## 5. Риски и контроль

- props не меняются → `assertInertia`-тесты страниц остаются главным стражем;
  `docs/props-contract.md` не трогаем.
- cookie-поведение — отдельные тесты `QuickFilterCookieTest`/`RatingFilterCookieTest`;
  после переноса добавляем unit-тесты `PostListFilters` (URL перекрывает cookie,
  пустой `rating` = сброс, мусор → null, гостю cookie не читается).
- D-1 (числовой id только для public+active) — `PostAddressTest`, `PostPagesTest`.
- `app()` → инъекция: поведение не меняется, но ловим забытые зависимости PHPStan'ом.
- Миграции и маршруты в 6.5.1–6.5.3 не меняются.

## 6. Решение, которое нужно подтвердить

**Вариант A (рекомендую):** один `PostController` как HTTP-адаптер (~150–180 строк),
вся логика — в сервисах; записи остаются в нём.
**Вариант B:** дополнительно разделить контроллеры на `PostController` (чтение) и
`PostInteractionController` (загрузка/правка/удаление/голоса/жалобы/перенос детей).

## 7. Статус (2026-12-13)

Владелец выбрал **вариант A** — один тонкий контроллер.

- [x] 6.5.1 — `PostListFilters`, `PostFeedService`, `RelatedPostsService`,
  `PostIndexPageService`; `HomeController` больше не вызывает `PostController`.
- [x] 6.5.2 — `PostResolver`, `PostPageService`, `PostPermissions`; `show()` — 12 строк.
- [x] 6.5.3 — ADR-0027 + докблоки, `app()` в контроллерах не осталось.
- [x] 6.5.4 — не требуется (вариант A).

`PostController`: **405 → 175 строк**; `HomeController` — 79.
