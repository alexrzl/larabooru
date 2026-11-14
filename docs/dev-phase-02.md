# Фаза 2 — Аутентификация и авторизация

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 2). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 2. Аутентификация и авторизация 🔗 ✅ закрыта 2026-11-14

#### 2.1. Аутентификация (Fortify ^1.38) ✅ (2026-11-14)
- [x] Laravel Fortify: регистрация, логин, восстановление пароля (starter kit уже включает) — проверено: вьюхи на Inertia (`auth/Login`, `auth/Register`, `auth/ForgotPassword`, `auth/ResetPassword`, `auth/VerifyEmail`, `auth/TwoFactorChallenge`, `auth/ConfirmPassword`), `home` = `/dashboard`
- [x] Email-верификация (опционально, конфигом) — `FORTIFY_EMAIL_VERIFICATION` (ADR-0013): local — `false`, staging/prod — `true`; фича Fortify **включена всегда** (нужны маршруты/UI/Wayfinder), требование подтверждения решает `User::hasVerifiedEmail()` через `fortify.enforce_email_verification`; в `phpunit.xml` выставлено `true` → все тесты верификации выполняются (0 skipped)
- [x] Rate limiting на login/register/forgot — `login` 5/мин по IP+email (было), **`register` 3/час по IP** (9.2) и **`forgot` 3/час по IP** — новые лимитеры + `App\Http\Middleware\ThrottleAuthRoutes`, потому что Fortify ограничивает только login/two-factor/passkeys/verification
- [x] 2FA (TOTP) — если решено на Фазе 0 — включена `Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true])` (ADR-0013: опционально для всех ролей), UI в `settings/Security`, тесты `SecurityTest`
- [x] **Passkeys (Laravel 13):** если решено — **не включаем** (ADR-0012): `Features::passkeys()` в `config/fortify.php` закомментирован, UI удалён, `PasskeysDisabledTest` фиксирует решение
- [x] Сессии в Redis — `.env.example` и `docker-compose.yml` используют `SESSION_DRIVER=redis` (staging/prod); локально `database`, т.к. Redis в Windows не установлен (согласовано 2026-11-14)
- [x] Sanctum: конфиг, токены для API — `HasApiTokens` добавлен `User`, `config/sanctum.php` опубликован, миграция `personal_access_tokens` применена; эндпоинты `/api/v1/auth/*` — Фаза 7
- [x] Middleware `EnsureEmailIsVerified`, `EnsureUserIsNotBanned` — `verified` (встроенный) работает с учётом флага верификации; `App\Http\Middleware\EnsureUserIsNotBanned` создан, зарегистрирован alias `not-banned` и добавлен в web-группу (активный бан → разлогин + сообщение `common.account_banned`)
- [x] Логирование IP при логине → `ip_logs` — слушатель `App\Listeners\LogUserLoginIp` пишет `ip_logs` и обновляет `users.last_logged_in_at`

**Тесты блока 2.1:** `tests/Feature/Auth/{AuthRateLimitTest,BannedUserTest,LoginIpLogTest,EmailVerificationConfigTest}.php` — 13 passed; полный прогон: 58 passed, 9 skipped (только тесты email-верификации), PHPStan 0 ошибок, `pint --test` 129 файлов.

#### 2.2. RBAC ✅ (2026-11-14)
- [x] `spatie/laravel-permission` (`^8.3`): настройка — установлен, `config/permission.php` опубликован, `User` с `HasRoles`; alias-ы `role`/`permission`/`role_or_permission` зарегистрированы в `bootstrap/app.php` (с Laravel 11+ пакет их сам не регистрирует)
- [x] Seeder ролей/разрешений (раздел 5.2) — `database/seeders/RoleAndPermissionSeeder.php`: 41 разрешение, роли `user` (25), `moderator` (38), `admin` (41), гость — 5 view-гейтов; полная матрица зафиксирована в **ADR-0018**; в `DatabaseSeeder` тестовый пользователь получает `admin` локально и `user` в остальных окружениях; сид идемпотентен
- [x] Middleware `role:admin` для админских маршрутов — алиасы spatie зарегистрированы, покрыто тестами (`role:admin` → 403 для `user`, 200 для `admin`; `permission:users.ban` → 403 для `user`, 200 для `moderator`)
- [x] Policies — **12 политик** в `app/Policies/` (2026-11-14): `PostPolicy` (view, create, update, delete, vote, favorite, flag), `CommentPolicy` (view, create, delete, moderate), `TagPolicy`, `TagAliasPolicy` (create, approve, delete), `TagImplicationPolicy`, `ArtistPolicy`, `PoolPolicy` (приватные пулы), `NotePolicy` (view/update/delete/moderate), `DmailPolicy` (только участники и стафф), `ForumTopicPolicy` (правка своей темы до блокировки), `UserPolicy` (ban, updateRole + запрет на себя), `AnalyticsPolicy` (регистрируется явно через `Gate::policy`, т.к. имя не по конвенции). Общий трейт `App\Policies\Concerns\ChecksRoles` (`isStaff`).
- [x] **Использовать `#[Authorize]` атрибут** на методах контроллеров вместо `$this->authorize()` — проверено на фикстуре `tests/Fixtures/AuthorizedPostController.php` (`#[Authorize('update', 'post')]` → `can:update,post` с route-model-binding): владелец — 200, посторонний — 403, гость — редирект на логин. Применять с Фазы 6, когда появятся бизнес-контроллеры.
- [x] Feature-тесты: каждый запрет — 403 для не-владельца роли — `tests/Feature/Auth/RbacTest.php` (8 тестов: матрица ролей, гостевые гейты, оба middleware, идемпотентность сидера)
- [x] **Проверить, что все контроллеры, где есть бизнес-логика, делегируют её в Action/Service** — проверено: `HealthController` (проверки), `Settings\ProfileController` и `Settings\SecurityController` (Fortify-экшены + Inertia), бизнес-логики в контроллерах нет; критерий — для Фаз 6+

**Тесты блока 2.2:** `RbacTest` — 8 passed; полный прогон 66 passed / 10 skipped; `php artisan db:seed` проверен вживую (3 роли, 41 разрешение, 25/38/41, повторный запуск не дублирует).

#### 2.3. Интеграция с Inertia ✅ (2026-11-14)
- [x] `HandleInertiaRequests`: `auth.user` (`id`, `name`, `email`, `avatar`, `permissions`, `roles`) + `flash` (`success`/`error`/`info` из сессии) + `locale` + `translations` + `name` — см. раздел 10.2; форма `auth.user` расширена полями `email`/`avatar` (нужны UI starter kit) — TZ 10.2 и `docs/props-contract.md` обновлены в этом же коммите
- [x] Svelte-стор `useAuth.ts` с типами — `resources/js/composables/useAuth.ts` (`user()`, `isAuthenticated()`, `can(permission)`, `hasRole(role)`); типы — `resources/js/types/auth.ts` (`User`, `Auth`, `FlashMessages`), `types/global.d.ts` дополнен `flash`
- [x] **Правило**: при изменении props — обновлять `interface Props` и `assertInertia`-тест — зафиксировано; пример: `tests/Feature/SharedPropsTest.php` (гость → `auth.user = null`, авторизованный → id/name/email/avatar/permissions/roles, `flash` из сессии)

**Дополнительно по ходу блока:**
- Email-верификация: фича Fortify теперь **включена всегда** (нужны маршруты/UI/Wayfinder — иначе сборка падала на `@/routes/verification`), а требование подтверждения управляется ключом `fortify.enforce_email_verification` (`FORTIFY_EMAIL_VERIFICATION`): local — false, staging/prod — true. В `phpunit.xml` выставлено `true`, поэтому тесты starter kit по верификации выполняются (было 9 skipped → 0).
- Тосты: `lib/flash-toast.ts` слушает и `flash`-prop (10.2), и flash-события Inertia (`Inertia::flash('toast')` starter kit).

**Тесты блока 2.3:** `SharedPropsTest` — 3 passed; полный прогон **78 passed** (308 assertions, 0 skipped); PHPStan 0 ошибок; `pint --test` 133 файла; `svelte-check` 0 ошибок; `npm run build` OK.

**Приёмка фазы 2:** ✅ 12 Policies протестированы (`tests/Feature/Auth/PolicyTest.php` — 12 тестов), роли работают (`RbacTest`), DMail недоступен чужому (`DmailPolicy`), Passkeys выключены по ADR-0012. Итог фазы: **132 passed** (495 assertions), PHPStan level 7 — 0 ошибок, `pint --test` — 227 файлов.

---
