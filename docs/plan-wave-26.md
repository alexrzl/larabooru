# Волна 26 — техническое: API-видимость, ULID и индекс порядка пула

> Запрос владельца 2026-12-05: «техническая волна». Без новых фич — закрываем
> расхождения API/веба и известную стоимость запроса порядка пула.

## 1. API: видимость при добавлении в пул

Веб-контроллер (`PoolPostController::store`) отсекает чужой private/pending
пост (`Gate::denies('view', $post)` → 422 `post_not_found`, ADR-0020). API
(`Api\V1\PoolPostController::store`) проверял только существование: владелец
пула мог добавить чужой скрытый пост по id/ULID — расхождение с вебом и
утечка факта существования через ответ.

**Правка:** в API та же проверка `Gate::denies('view', $post)` → 422
`post_id` (`common.post_not_found`), без различия 403/422.

## 2. API: регистронезависимый ULID

`Api\V1\PoolPostController::resolvePost()` искал ULID без `Str::upper`, хотя
ULID регистронезависим по спецификации и веб нормализует. Приводим к верхнему
регистру; добавляем тест на lowercase.

## 3. Индекс под порядок «родитель первым»

`Pool::posts()` сортирует по `exists (... children.parent_id = posts.id and
children.deleted_at is null)`. Есть `posts_parent_id_index`, но без условия
`deleted_at is null`; добавляем **partial index**
`posts_parent_id_live_index ON posts (parent_id) WHERE deleted_at IS NULL`.
Схема не меняется (только индекс), миграция идемпотентна через `CREATE INDEX`
(без `CONCURRENTLY`, стенд маленький).

## 4. Инварианты

- Поведение веба не меняется; API становится строже только для скрытых чужих
  постов (422 вместо молчаливого добавления).
- Идемпотентность добавления (повтор → 200 `added=false`) сохраняется.
- Индекс не влияет на данные и контракты; миграция откатывается `DROP INDEX`.

## 5. Приёмка

- API-тесты: чужой private пост → 422; свой private → 201; lowercase ULID →
  201; soft-deleted → 422.
- Миграция проходит в полном Pest (RefreshDatabase) и на стенде.
- PHPStan/Pint/переводы; полный Pest; деплой и smoke.

## 6. Pro-ревью 2026-12-05

(заполняется после ревью)
