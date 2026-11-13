# Фаза 9 — Безопасность

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 9). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 9. Безопасность

#### 9.1. Санитизация
- [ ] `spatie/laravel-html-sanitizer` или HTML Purifier
- [ ] Санитизация `comments.body`, `forum_posts.body`, `notes.body`, `dmails.body`, `pools.description`
- [ ] Whitelist: `p, br, strong, em, a, code, blockquote, ul, ol, li`
- [ ] Svelte: не использовать `{@html}` без явной санитизации

#### 9.2. Rate limiting
- [ ] `login` — 5/мин по IP + email
- [ ] `register` — 3/час по IP
- [ ] `upload` — 10/час user, 60/час moderator
- [ ] `api`, `api-authenticated`, `api-upload`
- [ ] `search` — 30/мин
- [ ] `comment` — 20/час user

#### 9.3. CSRF, CSP, заголовки
- [ ] CSRF — встроенный
- [ ] Middleware `SecurityHeaders`: CSP, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy
- [ ] CSP: `default-src 'self'`, `img-src 'self' data:`, `media-src 'self'`, `script-src 'self'`, `connect-src 'self' wss://...`
- [ ] HSTS в prod

#### 9.4. SSRF-защита (batch upload по URL, если будет)
- [ ] Только `http`/`https`
- [ ] Блокировка приватных IP (10.x, 172.16-31.x, 192.168.x, 127.x, ::1)
- [ ] Ограничение размера, таймауты
- [ ] Проверка Content-Type

#### 9.5. Прочее
- [ ] Cookies: `HttpOnly`, `Secure`, `SameSite=Lax`
- [ ] Пароли — Argon2id
- [ ] Аудит админских действий в `moderation_actions`
- [ ] Проверка файлов через Imagick/ffprobe (реальная природа)

**Приёмка фазы 9:** OWASP Top 10 покрыт, тесты на XSS/CSRF зелёные, rate limits работают.

---
