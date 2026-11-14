# Фаза 2 — Аутентификация и авторизация

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 2). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 2. Аутентификация и авторизация 🔗

#### 2.1. Аутентификация (Fortify ^1.38) ✅ (2026-11-14)
- [x] Laravel Fortify: регистрация, логин, восстановление пароля (starter kit уже включает) — проверено: вьюхи на Inertia (`auth/Login`, `auth/Register`, `auth/ForgotPassword`, `auth/ResetPassword`, `auth/VerifyEmail`, `auth/TwoFactorChallenge`, `auth/ConfirmPassword`), `home` = `/dashboard`
- [x] Email-верификация (опционально, конфигом) — управляется `FORTIFY_EMAIL_VERIFICATION` (ADR-0013): local — `false`, staging/prod — `true`; `User::hasVerifiedEmail()` учитывает флаг; локально 9 тестов starter kit по верификации пропускаются, в CI (`.env.example` = true) выполняются
- [x] Rate limiting на login/register/forgot — `login` 5/мин по IP+email (было), **`register` 3/час по IP** (9.2) и **`forgot` 3/час по IP** — новые лимитеры + `App\Http\Middleware\ThrottleAuthRoutes`, потому что Fortify ограничивает только login/two-factor/passkeys/verification
- [x] 2FA (TOTP) — если решено на Фазе 0 — включена `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])` (ADR-0013: опционально для всех ролей), UI в `settings/Security`, тесты `SecurityTest`
- [x] **Passkeys (Laravel 13):** если решено — **не включаем** (ADR-0012): `Features::passkeys()` в `config/fortify.php` закомментирован, UI удалён, `PasskeysDisabledTest` фиксирует решение
- [x] Сессии в Redis — `.env.example` и `docker-compose.yml` используют `SESSION_DRIVER=redis` (staging/prod); локально `database`, т.к. Redis в Windows не установлен (согласовано 2026-11-14)
- [x] Sanctum: конфиг, токены для API — `HasApiTokens` добавлен `User`, `config/sanctum.php` опубликован, миграция `personal_access_tokens` применена; эндпоинты `/api/v1/auth/*` — Фаза 7
- [x] Middleware `EnsureEmailIsVerified`, `EnsureUserIsNotBanned` — `verified` (встроенный) работает с учётом флага верификации; `App\Http\Middleware\EnsureUserIsNotBanned` создан, зарегистрирован alias `not-banned` и добавлен в web-группу (активный бан → разлогин + сообщение `common.account_banned`)
- [x] Логирование IP при логине → `ip_logs` — слушатель `App\Listeners\LogUserLoginIp` пишет `ip_logs` и обновляет `users.last_logged_in_at`

**Тесты блока 2.1:** `tests/Feature/Auth/{AuthRateLimitTest,BannedUserTest,LoginIpLogTest,EmailVerificationConfigTest}.php` — 13 passed; полный прогон: 58 passed, 9 skipped (только тесты email-верификации), PHPStan 0 ошибок, `pint --test` 129 файлов.

#### 2.2. RBAC
- [ ] `spatie/laravel-permission` (`^8.3`): настройка
- [ ] Seeder ролей/разрешений (раздел 5.2)
- [ ] Middleware `role:admin` для админских маршрутов
- [ ] Policies:
  - [ ] `PostPolicy` (view, create, update, delete, vote, favorite, flag)
  - [ ] `CommentPolicy`, `TagPolicy`, `TagAliasPolicy`, `TagImplicationPolicy`
  - [ ] `ArtistPolicy`, `PoolPolicy`, `NotePolicy`, `DmailPolicy`
  - [ ] `ForumTopicPolicy`, `UserPolicy`, `AnalyticsPolicy`
- [ ] **Использовать `#[Authorize]` атрибут** на методах контроллеров вместо `$this->authorize()`, где это уместно (Laravel 13)
- [ ] Feature-тесты: каждый запрет — 403 для не-владельца роли
- [ ] **Проверить, что все контроллеры, где есть бизнес-логика, делегируют её в Action/Service** (см. раздел 1.3)

#### 2.3. Интеграция с Inertia
- [ ] `HandleInertiaRequests`: `auth.user` (id, name, permissions), `roles`, `flash`, `locale`, `translations` — см. раздел 10.2
- [ ] Svelte-стор `useAuth.ts` с типами
- [ ] **Правило**: при изменении props в любом контроллере — обновить `interface Props` в Svelte-странице и `assertInertia`-тест (раздел 10.4)

**Приёмка фазы 2:** все Policies протестированы, роли работают, DMail недоступен чужому, Passkeys работают (если включены).

---
