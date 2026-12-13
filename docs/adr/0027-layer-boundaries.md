# ADR-0027. Границы слоёв: Controllers / Actions / Services / Support / Repositories

- **Статус:** принято
- **Дата:** 2026-12-13
- **Пункт:** G6 внешнего ревью бэкенда 2026-12-12 (коммит `84c85c4`); решение владельца 2026-12-13
- **Связанные:** `docs/review-2026-12-12-backend.md` (шаг 6), `docs/plan-wave-36.md`,
  `TZ_DEVELOPER.md` 1.3 (слои), `docs/props-contract.md`

## Контекст

К шагу 6 ревью `PostController` вырос до 405 строк: в нём жили cookie-фильтры,
сборка поискового запроса, сортировка и пагинация, связанные теги и посты, карта
`can.*`, резолв адреса поста (D-1) и сборка props страницы. Часть зависимостей
доставалась через `app(...)`, из-за чего границы слоёв были неявными: новый код
мог положить запрос в контроллер, а бизнес-правило — в `Support`.

Ревью (G6) просило «зафиксировать в ADR, что куда кладётся, и разгрузить
контроллер». Этот ADR фиксирует правила; разгрузка выполнена в волне 36
(`PostListFilters`, `PostFeedService`, `PostPageService`, `PostResolver`,
`PostPermissions`, `RelatedPostsService`).

## Решение

| Слой | Что кладём | Чего не делаем |
|---|---|---|
| **Controllers** (`app/Http/Controllers`) | HTTP-адаптер: FormRequest → Action/Service → `Inertia::render`/JSON. Авторизация — `#[Authorize]`/Policy. | Никаких `whereRaw`, cookie-парсинга, `app()`, бизнес-правил и прямых `DB::`-запросов. |
| **Requests** (`app/Http/Requests`) | Валидация и нормализация входа (id/ULID, белые списки, лимиты). | Запись в БД, отправка событий, загрузка файлов. |
| **Actions** (`app/Actions`) | **Одна операция записи**: транзакция, блокировки, события, побочные эффекты. Принимает актора и валидированные данные. | HTTP/Inertia, рендеринг, чтение для страниц. |
| **Services** (`app/Services`) | Читающие модели и переиспользуемая доменная логика: фильтры, лента, страница, связанные сущности, счётчики. Может ходить в БД и кэш. | HTTP-ответы, рендеринг, `abort()`/`redirect()`. |
| **Repositories** (`app/Repositories`) | Только кэширующее чтение (`PostRepository`, `TagRepository`, `UserRepository`). | Бизнес-правила, запись, авторизация. |
| **Support** (`app/Support`) | Чистые хелперы без домена: URL постов, массивы, медиа-пути, `AfterCommit`, `PaginationProps`. | Запросы к БД, зависящие от запроса правила. |
| **Resources** (`app/Http/Resources`) | Сериализация модели в ответ (JSON:API/Inertia props). | Новые запросы, кроме явно разрешённого `withCount`/`relationLoaded`-веток. |
| **Jobs** (`app/Jobs`) | Асинхронная операция: идемпотентная, с `#[Timeout]`/`#[Tries]`, при необходимости `ShouldBeUnique`. | HTTP-контекст, рендеринг. |

**Направление зависимостей:** Controller → Action/Service → Repository/Support.
Services и Actions не зависят от Controllers; Support не знает о домене;
Requests не вызывают Actions.

**Правило для нового кода:** если фрагмент нужен двум входам (веб + API) или
его хочется протестировать без HTTP — это Service; если меняет состояние —
Action; если это чистое преобразование — Support.

## Последствия

- `PostController` — HTTP-адаптер (~200 строк): `index`/`show` делегируют
  сервисам, запись — Actions; `app()` в нём больше нет.
- Props-контракт не менялся: форма `posts/Index` и `posts/Show` та же,
  `docs/props-contract.md` правок не требует.
- Новые сервисы покрыты тестами (фильтры — unit, лента/страница — feature),
  существующие `assertInertia`-тесты остаются стражем формы props.
- Правило проверяется на ревью; при нарушении — ссылка на этот ADR.
