# Фаза 2 — Аутентификация и авторизация

> Источник: [`TZ_DEVELOPER.md`](../TZ_DEVELOPER.md), раздел 2 (ФАЗА 2). Это выжимка фазы; при расхождении прав мастер-документ.
> Роль-владелец и связь с AI-фазами — в [`docs/README.md`](README.md).

### ФАЗА 2. Аутентификация и авторизация 🔗

#### 2.1. Аутентификация (Fortify ^1.38)
- [ ] Laravel Fortify: регистрация, логин, восстановление пароля (starter kit уже включает)
- [ ] Email-верификация (опционально, конфигом)
- [ ] Rate limiting на login/register/forgot
- [ ] 2FA (TOTP) — если решено на Фазе 0
- [ ] **Passkeys (Laravel 13):** если решено — включить `Features::passkeys()` в `config/fortify.php`, добавить UI на странице логина/настроек
- [ ] Сессии в Redis
- [ ] Sanctum: конфиг, токены для API
- [ ] Middleware `EnsureEmailIsVerified`, `EnsureUserIsNotBanned`
- [ ] Логирование IP при логине → `ip_logs`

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
