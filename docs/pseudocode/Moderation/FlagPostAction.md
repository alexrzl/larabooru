# Псевдокод: жалоба на пост (`FlagPostAction`)

> Задача: AI-Фаза 6.5 (TZ_DEVELOPER.md 6.5), заготовка `app/Actions/Moderation/FlagPostAction.php`.
> Формат: `TZ_DEVELOPER.md` раздел 11. Псевдокод — рекомендация, не контракт.

```pascal
ФУНКЦИЯ FlagPost(Пользователь: User; Пост: Post; Причина: строка): FlaggedPostDetail
// Предусловия:
//   Пользователь не автор поста (свои посты не жалуем — проверка в политике/UI)
// Постусловия:
//   Создана запись `flagged_post_details` (user_id, post_id, reason)
// Побочные эффекты: broadcast `PostFlagged` в `moderation.queue`

НАЧАЛО
  // 1. Повторная жалоба того же пользователя на тот же пост — отказ
  ЕСЛИ Существует(flagged_post_details, post_id = Пост.id, user_id = Пользователь.id,
                  is_resolved = false) ТОГДА
    ИСКЛЮЧЕНИЕ ДоменнаяОшибка('already_flagged')
  КОНЕЦ_ЕСЛИ

  // 2. Запись жалобы (пустая причина → null)
  Запись := FlaggedPostDetails.Создать(post_id = Пост.id,
                                      user_id = Пользователь.id,
                                      reason = Причина или null)

  // 3. Очередь модерации в реальном времени (ADR-0021)
  ОтправитьСобытие PostFlagged(Запись)

  // 4. Автоскрытие по порогу жалоб — отдельный джоб (AutoFlagPostJob)
  AutoFlagPostJob.ПоставитьВОчередь(Пост.id)

  ВЕРНУТЬ Запись
КОНЕЦ
```

**Замечания для разработчика:**

- В схеме нет `unique(user_id, post_id)` — проверка дубля только здесь; при массовых жалобах возможна гонка, лечится уникальным индексом (миграция).
- `PostFlagged` уходит в приватный канал `moderation.queue` — подписка уже есть на странице `admin/flagged`.
- Статус поста здесь **не** меняется: это делает `AutoFlagPostJob` (порог из конфига) или модератор через `ResolveFlagAction`.
- Причина — свободный текст до 2000 символов (валидация `StoreFlagRequest`).