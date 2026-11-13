# AI-фаза 9 — Переводы (ru + en)

> Источник: [`TZ_AI.md`](../TZ_AI.md), раздел «ФАЗА 9». Это выжимка фазы; при расхождении прав мастер-документ.
> Промпт для запуска — [`PROMPTS_AI.md`](../PROMPTS_AI.md).

## ФАЗА 9. Переводы (ru + en)

- [ ] `lang/ru/common.php` (кнопки, статусы, навигация)
- [ ] `lang/ru/validation.php`, `lang/ru/auth.php`
- [ ] `lang/ru/posts.php`, `tags.php`, `forum.php`, `pools.php`, `notes.php`, `dmails.php`, `users.php`, `admin.php`
- [ ] То же для `lang/en/` (перевод по ключам — можно машинный, с пометкой на вычитку)
- [ ] Grep-скрипт в CI: каждый `$t('...')` из `resources/js/` есть в обоих языках

**Приёмка фазы 9:** скрипт-проверка зелёная, `$t` работает без fallback на ключ.

---
