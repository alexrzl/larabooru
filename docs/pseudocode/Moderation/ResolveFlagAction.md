# Псевдокод: закрытие жалобы (`ResolveFlagAction`)

> Задача: AI-Фаза 8, заготовка `app/Actions/Moderation/ResolveFlagAction.php`.
> Источник: `TZ_DEVELOPER.md` 6.5 (модерация), 4.3 (`moderation_actions`).
> Формат: `TZ_DEVELOPER.md` раздел 11. Псевдокод — рекомендация, не контракт.

```pascal
ПРОЦЕДУРА ResolveFlag(Модератор: User; Жалоба: FlaggedPostDetail; УдалитьПост: bool)
// Предусловия:
//   Модератор имеет `moderation.resolve`; Жалоба.is_resolved = false
// Постусловия:
//   Жалоба закрыта; при УдалитьПост — пост помечен удалённым;
//   в `moderation_actions` записано действие
// Побочные эффекты: broadcast `PostStatusChanged`, счётчики

НАЧАЛО
  ЕСЛИ Жалоба.is_resolved ТОГДА
    ИСКЛЮЧЕНИЕ ДоменнаяОшибка('already_resolved')   // идемпотентность на уровне API
  КОНЕЦ_ЕСЛИ

  ТРАНЗАКЦИЯ
    Жалоба.Обновить(is_resolved = true,
                    resolved_by = Модератор.id,
                    resolved_at = Сейчас())

    ЕСЛИ УдалитьПост ТОГДА
      Пост := Жалоба.post
      Пост.Обновить(status = 'deleted')
      // Мягкое удаление (posts.deleted_at) — отдельный шаг; в ТЗ статус + deleted_at
      ПересчитатьСчётчикиПостов([Пост.id])
      ОтправитьСобытие PostStatusChanged(Пост)        // ADR-0021
    КОНЕЦ_ЕСЛИ

    МодерацияActions.Создать(actor_id = Модератор.id,
                             action = ПРИ_УДАЛЕНИИ 'flag_delete' ИНАЧЕ 'flag_resolve',
                             subject_type = 'post', subject_id = Жалоба.post_id,
                             reason = Жалоба.reason,
                             metadata = {flag_id: Жалоба.id})
  КОНЕЦ_ТРАНЗАКЦИИ
КОНЕЦ
```

**Замечания для разработчика:**

- «Отклонить жалобу» (пост оставить) и «удалить пост» — два исхода одной операции; UI передаёт флаг.
- `moderation_actions` — полиморфная запись без FK (ТЗ 4.3): переживает удаление поста.
- Если пост уже удалён, повторный resolve должен быть идемпотентным (проверка `is_resolved`).
- Уведомление автору жалобы о решении — не требуется ТЗ (только админ-очередь).