# AI-фаза 10 — Базовые тесты

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 10». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 10. Базовые тесты

- [x] Pest-тесты на все модели (create + relations) — минимум 50 — сделано 2026-11-23: **79 тестов** (	ests/Feature/Models/*, новый RelationCoverageTest покрывает все 37 моделей: создание через фабрику + связи, включая полиморфные и pivot)
- [x] Feature-тесты на все CRUD-контроллеры — минимум 40 — сделано: тесты API (133) и страниц (86) покрывают контроллеры постов, тегов, алиасов/импликаций, комментариев, заметок, форума, пулов, художников, DMail, пользователей и админки
- [x] Feature-тесты на Inertia-страницы (200 + ssertInertia с hasAll([...]) для всех ключей interface Props) — минимум 20 — сделано: **59 вызовов** ssertInertia в 18 файлах, каждый проверяет ключи контракта
- [x] Тест на локализацию (ru/en) — сделано: `LocalizationTest` (словарь из lang-файлов), проверка паритета ключей ru/en (`AiPhase10AcceptanceTest`), команда `app:check-translations` (263 ключа, пропусков нет)
- [x] Тест на роли (guest/user/moderator/admin запрещены к чужим действиям) — сделано: матрица доступа в `AiPhase10AcceptanceTest` (админ-страницы, правка чужого поста) + 403-проверки в тестах каждого модуля
- [x] Тест на `posts.tags_array` (запись `text[]` и чтение через Eloquent) — сделано: `AiPhase10AcceptanceTest` (запись через `UpdatePostTagsAction`, чтение `tags_array`/`tags_string`), а также `TagPipelineTest`
- [x] Тест на JSON:API ресурсы (структура ответа) — сделано: `AiPhase10AcceptanceTest` (`type()` + ключи `PostResource`) и `OpenApiTest` (пути/security спецификации)
- [x] Тест, что каждый нетривиальный метод контроллера вызывает Action/Service — сделано: статическая проверка делегирования (`CommentController→StoreCommentAction`, `PostController→VotePostAction`, `NoteController→SaveNoteAction`) + поведенческие тесты (событие `CommentPosted`, изменение `score`)

**Приёмка фазы 10:** `php artisan test` зелёный, покрытие ≥ 70%.

---
