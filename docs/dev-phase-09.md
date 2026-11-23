# Фаза 9 — Безопасность

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 9). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 9. Безопасность

#### 9.1. Санитизация
- [x] `spatie/laravel-html-sanitizer` или HTML Purifier — сделано 2026-11-23: свой `App\Support\Html\HtmlSanitizer` (DOMDocument + whitelist) вместо пакета — установка требует сети. Проверено тестами XSS
- [x] Санитизация `comments.body`, `forum_posts.body`, `notes.body`, `dmails.body`, `pools.description` — сделано 2026-11-23: трейт `App\Models\Concerns\SanitizesHtml` на моделях `Comment`, `ForumPost`, `Note`, `Dmail`, `Pool` (все пути записи: веб, API, сидеры)
- [x] Whitelist: `p, br, strong, em, a, code, blockquote, ul, ol, li` — сделано 2026-11-23: `p, br, strong, em, a, code, blockquote, ul, ol, li`; у ссылок только http/https/относительные + `rel=nofollow noopener`
- [x] Svelte: не использовать `{@html}` без явной санитизации — проверено 2026-11-23: `{@html}` только в `PaginationLinks.svelte` для меток пагинатора Laravel (уже экранированы движком); пользовательский контент рендерится как текст

#### 9.2. Rate limiting
- [x] `login` — 5/мин по IP + email — проверено 2026-11-23: лимитер Fortify `login` 5/мин по email+IP, тест: после 5 попыток 429
- [x] `register` — 3/час по IP — было: `RateLimiter::for('register')` 3/час + `ThrottleAuthRoutes` (проверено)
- [x] `upload` — 10/час user, 60/час moderator — сделано 2026-11-23: лимитер `upload` (10/час / 60/час по роли) на `POST /posts` и `POST /api/v1/posts`
- [x] `api`, `api-authenticated`, `api-upload` — `api` 60/мин, `api-authenticated` 300/мин; `api-upload` заменён на `upload` по ТЗ 9.2
- [x] `search` — 30/мин — сделано 2026-11-23: лимитер `search` на `GET /posts` и `POST /api/v1/posts/search`
- [x] `comment` — 20/час user — сделано 2026-11-23: лимитер `comment` на создание комментария (веб и API)

#### 9.3. CSRF, CSP, заголовки
- [x] CSRF — встроенный — проверено 2026-11-23: защита Laravel активна на web-маршрутах (`VerifyCsrfToken` в группе `web`), Inertia передаёт токен автоматически
- [x] Middleware `SecurityHeaders`: CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy — сделано 2026-11-23: `app/Http/Middleware/SecurityHeaders.php` + `config/security.php`
- [x] CSP: `default-src 'self'`, `img-src 'self' data:`, `media-src 'self'`, `script-src 'self'`, `connect-src 'self' wss://…` — сделано: базовые директивы + в local добавлены Vite (5173) и Reverb WS (8080), `style-src 'unsafe-inline'` (инлайн-стили компонентов), `object-src 'none'`, `frame-ancestors 'self'`
- [x] HSTS в prod — сделано 2026-11-23: только `app()->isProduction()` **и** HTTPS, `max-age` + `includeSubDomains` из конфига; тест проверяет, что вне prod заголовка нет

#### 9.4. SSRF-защита (batch upload по URL, если будет)
- [x] Только `http`/`https` — сделано 2026-11-23: `App\Support\Http\UrlGuard` (схемы из `security.ssrf.allowed_schemes`), тесты на `ftp://`
- [x] Блокировка приватных IP (10.x, 172.16-31.x, 192.168.x, 127.x, ::1) — сделано: проверяются **все** адреса хоста (A/AAAA) через `FILTER_FLAG_NO_PRIV_RANGE|NO_RES_RANGE`, включая `169.254.169.254`; тесты на каждый диапазон
- [x] Ограничение размера, таймауты — сделано: `security.ssrf.max_bytes` (10 МиБ) и `timeout` (10 с) в конфиге + геттеры `UrlGuard`; тест на переопределение
- [x] Проверка Content-Type — сделано: whitelist `image/*`, `video/*`, `application/octet-stream` (`isAllowedContentType`), тесты на `text/html` и параметры в заголовке

#### 9.5. Прочее
- [x] Cookies: `HttpOnly`, `Secure`, `SameSite=Lax` — проверено 2026-11-23: `http_only=true`, `same_site=lax`, `secure` по умолчанию включается в prod (`env('SESSION_SECURE_COOKIE', env('APP_ENV') === 'production')`)
- [x] Пароли — Argon2id — сделано 2026-11-23: `config/hashing.php` с драйвером `argon2id` (память/потоки/время из env, `HASH_DRIVER=bcrypt` как фолбэк), тест проверяет префикс `$argon2id$`
- [x] Аудит админских действий в `moderation_actions` — сделано 2026-11-23: добавлены `role_update` (смена роли), `tag_alias_approve`, `tag_implication_approve` (в Actions, покрывает веб и API); ранее — баны/разбаны, жалобы, автофлаг
- [x] Проверка файлов через Imagick/ffprobe (реальная природа) — проверено 2026-11-23: `ImageFileRule` (расширение + magic bytes + **реальное декодирование Imagick**), `VideoFileRule` (расширение + MIME) и `VideoService::process()` (ffprobe в задаче); тест: текст под именем `.png` → 422

**Приёмка фазы 9:** OWASP Top 10 покрыт, тесты на XSS/CSRF зелёные, rate limits работают.

---
