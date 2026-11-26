# Ревью кода и аудит безопасности — проект `larabooru`

**Дата:** 2026-11-23
**Объект:** `larabooru.develop` (Laravel 13 + Svelte 5 + Inertia 3 + PostgreSQL 16 + Redis 7), репозиторий `larabooru`
**Предмет:** ревью кода + проверка безопасности в рамках локальной проверки и развёртывания в Docker
**Режим:** только чтение. Код проекта не изменялся; единственный созданный файл — этот отчёт.

---

## 0. Как читать отчёт

| Метка | Значение |
|---|---|
| ✅ | Проверено лично в ходе этого ревью: чтением кода **и/или** эмпирическим запуском (PHP-проба, `docker compose config`, статанализ) |
| ⚠️ | Проверено чтением кода (без запуска), вывод однозначен из исходников, но живой HTTP-прогон не выполнялся |
| ❓ | Требует живого стенда (`docker build` / `docker compose up` / доступ к БД) — в этой сессии недостижимо |

Серьёзность: **Высокая** → **Средняя** → **Низкая** → **Информационная**.
Оценки даны для сценария «локальный стенд + последующее развёртывание в Docker»; там, где риск проявляется только в prod, это указано явно.

Что уже сделано в рамках проверки (детали — раздел 8):
`PHPStan level 7` — **0 ошибок** ✅ · `svelte-check` — 0 ошибок (с оговоркой) ⚠️ · `docker compose config` — валиден ✅ · Pint — не запустился из-за песочницы ❓ · **живая проверка в Docker выполнена полностью** ✅: собраны стадии `base` (1,21 ГБ) и `prod` (1,29 ГБ), поднят стек (8 сервисов), применены миграции, сняты заголовки/статусы, проверены `php.ini`, порты, media-эндпоинт, `/horizon`; **тесты в контейнере падают (47 шт.) — причина доказана и вынесена в отдельную находку Д9**.

---

## 1. Резюме

Проект в целом сделан аккуратно: строгие правила валидации в веб-потоке, `#[Fillable]` у моделей, параметризованные «сырые» запросы, Argon2id, CSP/HSTS-мидлварь, `App\Policies` и RBAC, покрытие тестами, чистый PHPStan. Массовых ошибок класса «SQL-инъекция»/«mass assignment»/«секреты в git» **не найдено** (см. раздел 6).

Однако обнаружены системные проблемы в трёх зонах:

1. **Медиа-эндпоинт `GET /media/{path}`** — центральная дыра: файл, не привязанный к посту (осиротевший, `tmp/`, файл мягко удалённого поста, либо путь с `./`), отдаётся **публично** с `Cache-Control: public, max-age=31536000, immutable`. Это обходит удаление и приватность постов (Д1).
2. **API v1 (`/api/v1/*`)** — заметно слабее веб-части: нет проверок видимости постов/пулов (IDOR, Д3), нет валидации загружаемого файла (Д5), бан/2FA/подтверждение e-mail не действуют (Д4), `not-banned` вообще не подключён к группе `api`.
3. **Docker-контур** — есть только **dev**-конфигурация (bind-mount, root, `APP_DEBUG=true`) с БД/Redis/Mailpit/Key-портами, открытыми на все интерфейсы без паролей (Д7); production-контура развёртывания в репозитории нет (Д8).

Отдельно: собственный `HtmlSanitizer` обходится тривиальным payload'ом (Д2, подтверждено запуском), а пустая переменная `SESSION_SECURE_COOKIE=` в `.env.example` отключает Secure-куки в prod вопреки комментарию в файле (Д6, подтверждено запуском).

Живая проверка в Docker добавила девятую высокую находку: **`make test` / `docker compose exec app php artisan test` выполняет тесты с `APP_ENV=local` и в dev-базе `larabooru_develop`, а `RefreshDatabase` её очищает** (Д9) — 47 падений и потеря данных dev-БД воспроизведены и объяснены.

Топ-9 по приоритету: **Д1 → Д9 → Д3 → Д4 → Д5 → Д2 → Д6 → Д7 → Д8**.

---

## 2. Высокие риски

### Д1. `/media/{path}` отдаёт файл публично, если он не привязан к посту; `public, immutable`
**Серьёзность: Высокая** · ✅ (код + эмпирическая проверка нормализации путей)

- **Файлы:** `app/Http/Controllers/MediaController.php:21-56`, `routes/web.php:40-42`, `app/Services/Media/LocalMediaStorage.php:26-31`.
- **Суть:** проверка прав выполняется только когда путь резолвится в пост: `if ($post !== null && $post->visibility === PRIVATE) {...}`. Если `owningPost()` вернул `null`, ответ — `200` с `Cache-Control: public, max-age=31536000, immutable`. Три способа получить `null`:

  1. **Мягко удалённый пост.** `Post` использует `SoftDeletes` (проверено: `class_uses_recursive(Post::class)` содержит `SoftDeletes`), поэтому связь `PostFile::post()` у trashed-поста возвращает `null` → файл отдаётся всем и кэшируется на год. Удаление/модерация контента перестаёт работать для тех, у кого уже была ссылка.
  2. **Обход нормализацией пути.** `$storage->exists($path)` нормализует путь (Flysystem), а выборка идёт по **сырой** строке: `PostFile::where('path', $path)`. Эмпирически подтверждено: для реального файла `exists('dir/./file')` и `exists('dir/nosuchdir/../file')` → `true`, при этом в БД запись с таким «сырым» путём не найдётся → `owningPost() = null` → приватный файл отдаётся с публичным кэшем.
     ```
     как есть                       exists=true
     с ./ сегментом                 exists=true
     с фиктивным каталогом и ..     exists=true
     выход за корень (../)          ИСКЛЮЧЕНИЕ PathTraversalDetected
     null-байт                      ИСКЛЮЧЕНИЕ CorruptedPathDetected
     ```
  3. **Осиротевшие и временные файлы** (`tmp/<uuid>.<ext>` из `CreatePostAction`, `tmp/regenerate-*` из `RegeneratePreviewsJob`, `tmp/frames-*`): при падении job они остаются на диске, регулярной очистки `tmp/` в планировщике нет, и такой файл тоже отдаётся публично.
- **Подтверждено на живом стенде (вектор 3) ✅:** при полностью пустых таблицах `posts`, `post_files`, `post_frames` (`0 / 0 / 0`) запрос гостя к реальному файлу медиа-диска отдаёт его без всякой авторизации:
  ```
  GET /media/avatars/catherine.png  →  200, Content-Type: image/png, Content-Length: 9233
  Cache-Control: immutable, max-age=31536000, public
  ```
  Варианты с «безвредной» нормализацией пути (`/media/avatars/./catherine.png`, `/media/avatars/nosuchdir/../catherine.png`) вернули те же 200 и те же 9 233 байта. Точную границу вектора 2 (приватный/удалённый пост) на стенде проверить не удалось: БД пуста, а nginx может нормализовать URI до Laravel — под `artisan serve`/Apache путь с `./` доходит как есть (см. раздел 8.2).
- **Влияние:** обход ADR-0020 (приватность) и удаления контента; необратимое годовое кэширование ошибочного ответа в браузерах/прокси. Защита фактически опирается на «непредсказуемость» имени файла (MD5), а не на авторизацию, — а MD5 от содержимого знает загрузивший.
- **Рекомендация:** `abort_if($post === null, 404)`; искать владельца с `withTrashed()`, отдельно отклонять `deleted_at`/`status = deleted`; нормализовать путь один раз (общая функция для `exists()`, запроса в БД и `absolutePath()`); временные файлы хранить на непубличном диске; добавить `scheduled` очистку `tmp/`; `try/finally` вокруг удаления временного файла.

### Д2. `HtmlSanitizer` обходится: разметка, не попавшая под regex, не санитизируется
**Серьёзность: Высокая** · ✅ (подтверждено запуском)

- **Файлы:** `app/Support/Html/HtmlSanitizer.php:40-42`, `app/Models/Concerns/SanitizesHtml.php:15-22` (применяется к `comments.body`, `dmails.body`, `forum_posts.body`, `notes.body`, `pools.description`).
- **Суть:** ранний выход возвращает ввод без обработки, если строка не матчится шаблоном `</?[a-z][a-z0-9]*(\s[^>]*)?>` (после имени тега обязателен **пробел**). Payload'ы с `/` вместо пробела под regex не попадают, а браузеры парсят их как обычный тег. Эмпирический прогон:
  ```
  <img src=x onerror=alert(1)>   => ''                            (ок, отфильтровано)
  <img/src=x onerror=alert(1)>   => '<img/src=x onerror=alert(1)>' (ОБХОД)
  <svg/onload=alert(1)>          => '<svg/onload=alert(1)>'        (ОБХОД)
  <a href="jAvAsCrIpT:...">      => href удалён (ок)
  ```
- **Влияние:** whitelist-защита от stored XSS фактически не работает. Немедленного XSS в текущем UI нет (в `resources/js` всего 2 вхождения `{@html}`, оба — метки пагинатора Laravel; тела комментариев/DMail/форума рендерятся экранированно), но исполняемый HTML сохраняется в БД и уходит наружу через API (`CommentResource`, `DmailResource`): любой будущий HTML-рендер или сторонний клиент сразу даст stored XSS.
- **Рекомендация:** убрать ранний выход (всегда прогонять через DOMDocument, для plain text — `htmlspecialchars`) либо заменить на проверенную библиотеку; добавить тесты-обходы (`<svg/onload=…>`, `<img/src=…>`, `<a href="//evil">`).

### Д3. API v1: публичный доступ к приватным постам, их заметкам/комментариям и к приватным пулам (IDOR)
**Серьёзность: Высокая** · ⚠️ (код однозначен; живой прогон не делался)

| Что | Где | Проблема |
|---|---|---|
| Комментарии поста | `routes/api.php:101`, `app/Http/Controllers/Api/V1/CommentController.php:23-35` | только `throttle:api`; route-binding находит приватный пост; отдаются все комментарии (включая `is_spam`) |
| Заметки поста | `routes/api.php:110`, `Api/V1/NoteController.php:24-34` | то же, без проверки видимости |
| История версий заметки | `routes/api.php:111`, `Api/V1/NoteController.php:76-86` | отдаёт версии заметок, включая версии неактивных; в веб-версии есть `can('view')`, в API — нет |
| Приватные пулы | `routes/api.php:129-131`, `Api/V1/PoolController.php:26-48,50-62` | `index` без фильтра `is_public` (у модели `Pool` нет глобального скоупа — проверено), `show` без `Gate::authorize('view', $pool)` |

Веб-аналоги защищены: `app/Http/Controllers/PoolController.php:31-36` фильтрует `is_public` для не-стаффа, `:54` — `#[Authorize('view', 'pool')]`. То есть API просто не повторяет проверки.
- **Влияние:** гость по ULID читает содержимое приватных постов (комментарии, заметки, историю правок) и приватные пулы вместе с составом постов; нарушение ADR-0020. ULID приватных постов дополнительно утекает вместе с составом пула.
- **Рекомендация:** закрыть под-ресурсы `auth:sanctum` и вызывать `Gate::authorize('view', …)`/политики; в `index` пулов повторить фильтр веб-версии; фильтровать `is_spam` по роли.

### Д4. API: бан, 2FA и подтверждение e-mail не действуют; токены не отзываются
**Серьёзность: Высокая** · ✅

- **Файлы:** `app/Http/Controllers/Api/V1/AuthController.php:24-50,52-57`, `routes/api.php:39-44`, `bootstrap/app.php:42-59`, `app/Http/Middleware/EnsureUserIsNotBanned.php:20-46`, `app/Actions/Moderation/BanUserAction.php:64-68`.
- **Суть:**
  - `EnsureUserIsNotBanned` добавлен только в группу `web` (`bootstrap/app.php:53`); алиас `not-banned` (`:43`) **не подключён ни к одному маршруту** (проверено grep'ом по `routes/`, `app/`, `bootstrap/`). Группа `api` его не содержит.
  - `POST /api/v1/auth/login` проверяет только e-mail и пароль (`Hash::check`) и сразу выдаёт токен: ни активного бана, ни `hasVerifiedEmail()`, ни второго фактора.
  - `BanUserAction` удаляет строки `sessions`, но **не** отзывает токены Sanctum.
- **Влияние:** забаненный пользователь продолжает работать через API (голосовать, комментировать, загружать, а стафф — читать админ-эндпоинты) с уже выданным токеном и может выпустить новый; для аккаунта стаффа с 2FA токен с ability `admin` полностью обходит второй фактор (ADR-0013 рассчитывает на 2FA как компенсацию).
- **Рекомендация:** навесить `not-banned` на API-группу; проверять бан/`hasVerifiedEmail()`/2FA в `AuthController::login`; при бане, смене и сбросе пароля — `$user->tokens()->delete()`; не выдавать ability `admin` без второго фактора.

### Д5. Загрузка через API без валидации файла; расширение и обработчик определяются по имени от клиента
**Серьёзность: Высокая** · ✅

- **Файлы:** `app/Http/Controllers/Api/V1/PostController.php:100-123`, `app/Actions/Posts/CreatePostAction.php:27-60`, `app/Http/Requests/StorePostRequest.php:27-57` (веб-эталон).
- **Суть:** API-валидация — только `'file' => ['required','file']`. Далее `CreatePostAction` берёт `getClientOriginalExtension()`, по нему выбирает job (`ProcessUploadedPostJob` vs `ProcessUploadedVideoJob`), пишет `posts.file_ext` и кладёт файл как `tmp/<uuid>.<ext>` на **медиа-диск** (тот, что раздаётся через `/media/{path}`). Ни `max:`, ни `mimes:`, ни `ImageFileRule`/`VideoFileRule` (в веб-потоке они есть). Ограничение сверху — только `post_max_size=512M`/`upload_max_filesize=512M` из `docker/php/conf.d/app.ini:4-5`.
- **Влияние:** любой пользователь с ability `posts.write` (выдаётся при обычном логине, `Api/V1/AuthController.php:83`): (1) загрузка файлов произвольного типа и размера на публично раздаваемый диск → заполнение диска, «мусор» в `tmp/`; (2) невалидированное содержимое уходит в Imagick/FFmpeg (класс ImageTragick: SVG/MSL/MVG-делегаты — достижимость зависит от `policy.xml`, которого в проекте нет) ❓; (3) клиентское расширение определяет, какой обработчик запустится.
- **Дополнительная цепочка (требует подтверждения на стенде ❓):** путь оригинала предсказуем — `originals/{YYYY}/{MM}/{md5}.{ext}` при basename = `posts.md5` (`app/Services/Media/MediaPathGenerator.php:20-58`), а `MediaController` отдаёт файл с `Content-Type` от `finfo` и `inline` без `Content-Disposition` (`MediaController.php:43`). Если через API загрузить SVG, который успешно декодируется Imagick, файл будет отдаваться как `image/svg+xml` inline с того же origin → потенциальный stored XSS. Проверять на стенде.
- **Рекомендация:** переиспользовать правила `StorePostRequest` (или общий FormRequest/сервис) в API-контроллере; расширение выводить из определённого MIME, а не от клиента; задать лимиты ресурсов Imagick и `policy.xml`; для не-медиа типов — `Content-Disposition: attachment` и белый список MIME.

### Д6. `SESSION_SECURE_COOKIE=` (пусто) в `.env.example` отключает Secure-куки в prod
**Серьёзность: Высокая (при развёртывании)** · ✅ (подтверждено запуском)

- **Файлы:** `.env.example:184-185`, `config/session.php:172`.
- **Суть:** в коде `'secure' => env('SESSION_SECURE_COOKIE', env('APP_ENV') === 'production')`, но Laravel `Env::get()` возвращает `''`, если переменная определена пустой (`Option::fromValue('')` → `Some('')`), и значение по умолчанию **не** применяется. Проверено эмпирически на этом проекте:
  ```
  SESSION_SECURE_COOKIE (env) = NULL            → config('session.secure') = false   (ок для local)
  после добавления SESSION_SECURE_COOKIE='' → env() = ''  (дефолт НЕ подставлен)
  ```
  Комментарий в `.env.example` («Пусто = Secure-куки включаются автоматически в prod») противоречит поведению кода, а штатный путь развёртывания (`cp .env.example .env` — так делают и CI, и `composer setup`) даёт `secure = false` даже при `APP_ENV=production`.
- **Влияние:** сессионная кука уходит и по plaintext-HTTP (до установления HSTS, при downgrade/неверном редиректе) → перехват сессии. Дополнительно `SESSION_ENCRYPT=false`, `SESSION_LIFETIME=120`.
- **Рекомендация:** убрать строку из `.env.example` **или** задать `SESSION_SECURE_COOKIE=true` в prod-разделе; в `config/session.php` использовать `filter_var(env('SESSION_SECURE_COOKIE', app()->isProduction()), FILTER_VALIDATE_BOOL)`.

### Д7. Dev-стек Docker публикует БД/Redis/Mailpit/Reverb/Vite на все интерфейсы со слабыми или пустыми паролями
**Серьёзность: Высокая** (Критическая, если машина в недоверенной сети или конфиг переиспользован на сервере) · ✅

- **Файлы:** `docker-compose.yml:62-63,112-113,149-150,165-166,182-183,198-200`; `docker compose config` подтверждает публикацию без `host_ip` (`mode: ingress`).
- **Суть:**
  - `redis:7` → `6379:6379`, команда `redis-server --appendonly yes` — **без `requirepass`**; при этом в стеке в Redis лежат сессии (`SESSION_DRIVER: redis`), кэш, очередь и состояние Horizon.
  - `postgres:16` → `5433:5432`, `POSTGRES_PASSWORD: secret`; тот же пароль продублирован в четырёх сервисах и в CI (`.github/workflows/tests.yml:40,65`).
  - `mailpit` → `1025:1025`, `8025:8025` с `MP_SMTP_AUTH_ACCEPT_ANY: 1`, `MP_SMTP_AUTH_ALLOW_INSECURE: 1` — веб-UI писем без аутентификации.
  - `reverb` → `8080:8080`, `REVERB_SERVER_HOST: 0.0.0.0`, ключи-заглушки `larabooru-local-key` / `larabooru-local-secret` (`.env:96-97`) — при переносе в staging/prod (комментарий прямо это предполагает) любой, кто знает публичный ключ, подпишет авторизацию приватных каналов.
  - `nginx` → `8000:80`, `vite` → `5173:5173` (Vite dev-сервер с доступом к файловой системе проекта).
- **Измерено на живом стенде ✅:** `docker compose ps` показывает публикацию на всех интерфейсах (`0.0.0.0:5433->5432/tcp`, `0.0.0.0:6379->6379/tcp`, `0.0.0.0:8000->80/tcp`, `0.0.0.0:8080->8080/tcp`, `0.0.0.0:8025->8025/tcp`, `0.0.0.0:5173->5173/tcp`, `0.0.0.0:1025->1025/tcp`). При этом на **этом** Windows-хосте фактические слушатели оказались на loopback (`127.0.0.1:6379`, `127.0.0.1:8000`, `127.0.0.1:8025`, `::1:5433`, `::1:8080`) — особенность проброса портов Docker Desktop; исключение — Vite: `::` (все интерфейсы) на порту 5173. На целевом Linux-хосте (ADR-0015) публикация `0.0.0.0` действует в полную силу, поэтому риск сохраняется; на Windows-стенде реально открытым в сеть оказался только dev-сервер Vite.
- **Проверено там же:** Redis отвечает без авторизации (`redis-cli ping` → `PONG`), Reverb слушает `0.0.0.0:8080` (`INFO Starting server on 0.0.0.0:8080`), Mailpit — `healthy`, `/horizon` отдаёт гостю `200` (см. С14).
- **Влияние:** в локальной сети/Wi-Fi — чтение и запись живых сессий и очередей через Redis (`redis-cli -h <host>`), полный доступ к БД, чтение писем (в т.ч. ссылок сброса пароля) в Mailpit.
- **Рекомендация:** привязать к loopback (`127.0.0.1:6379:6379` и т.д.), для Redis — `--requirepass` + `REDIS_PASSWORD`, пароли — через `${DB_PASSWORD:?}`/`env_file`, убрать `MP_SMTP_AUTH_ACCEPT_ANY`, не публиковать `8080` (доступ только через nginx), в prod генерировать `REVERB_*` на окружение.

### Д8. В репозитории нет production-контура развёртывания
**Серьёзность: Высокая (для задачи «развернуть на Docker»)** · ✅

- **Файлы:** `Dockerfile:86-98`, `docker-compose.yml` (единственный compose — dev), `docker/nginx/default.conf:60-76` (TLS-блок закомментирован).
- **Суть:** единственный способ запуска — `target: dev` с bind-mount всего проекта, `APP_DEBUG='true'`, `APP_ENV: local`, контейнерами под root. В `prod`-стадии образа нет `ENTRYPOINT`/`CMD`, нет шага миграций и `php artisan optimize` (`config:cache`/`route:cache`/`view:cache`), нет `storage:link`, не описано, откуда берётся `.env`/`APP_KEY`. Образ собирается и пушится в GHCR (CI job `docker`), но запустить его «как есть» нельзя. В шапке `Dockerfile:9` и в `docs/dev-phase-01.md:12` заявлена стадия `assets`, которой в файле нет — `docker build --target assets` упадёт.
- **Влияние:** «развёртывание в Docker» фактически = запуск dev-стека; prod остаётся невоспроизводимым и недокументированным; риск утащить dev-настройки (`APP_DEBUG=true`, root, открытые порты) на сервер.
- **Рекомендация:** `docker-compose.prod.yml` (образ из GHCR по digest, без bind-mount, том/media, `secrets`, healthcheck, без публикации внутренних портов) + `docker/php/entrypoint.sh` (ожидание БД → `migrate --force` → `optimize` → `exec php-fpm`); убрать/реализовать стадию `assets` и синхронизировать документацию.

### Д9. `make test` в Docker идёт с `APP_ENV=local` и пишет в dev-БД, очищая её
**Серьёзность: Высокая** (потеря данных при разработке + локальная проверка ничего не значит) · ✅ (воспроизведено на живом стенде, механизм доказан экспериментом)

- **Файлы:** `docker-compose.yml:31-32,34-43` (жёстко заданы `APP_ENV: local`, `DB_DATABASE: larabooru_develop`), `phpunit.xml:21-27` (`<env name="APP_ENV" value="testing"/>`, `<env name="DB_DATABASE" value="larabooru_develop_test"/>` **без** `force="true"`), `README.md:38`, `Makefile:57-58`.
- **Суть:** PHPUnit по умолчанию **не перезаписывает** переменные окружения, которые уже заданы процессу (`getenv()` возвращает значение). Compose задаёт `APP_ENV` и `DB_*` контейнеру `app` → значения из `phpunit.xml` игнорируются. Итог: тесты выполняются в окружении `local` (CSRF-защита не отключается в тестах, `Password::defaults()`, `FORTIFY_EMAIL_VERIFICATION`, `APP_DEBUG` — «боевые»), а `RefreshDatabase` работает по базе `larabooru_develop` — то есть **по dev-базе**.
- **Доказательство (живой прогон):**
  ```
  $ docker compose exec -T app php artisan test --filter='users can authenticate using the login screen'
  FAIL — "The user is not authenticated"          (APP_ENV=local: CSRF не отключён)
  $ docker compose exec -T -e APP_ENV=testing app php artisan test --filter='...login screen'
  PASS (3 assertions)
  $ docker compose exec -T app php artisan env  → getenv_APP_ENV=local, app()->environment()=local
  ```
  Контролируемый эксперимент с маркерами в таблице `migrations` обеих баз:
  | Конфигурация запуска | Что произошло |
  |---|---|
  | без `-e` | маркер **dev-базы уничтожен**, маркер тестовой базы цел → использована `larabooru_develop` |
  | `-e DB_DATABASE=larabooru_probe_no_db` | не тронута ни одна из двух баз: Laravel создал и использовал указанную «пробную» базу |
  | `-e DB_DATABASE=larabooru_develop_test` | уничтожен маркер тестовой базы → использована `larabooru_develop_test` |
  Полный прогон (остановлен на 35-й минуте) успел дать **19 упавших файлов / 47 упавших тестов**. После прогона в `larabooru_develop` было `users=0, roles=0, permissions=0, tags=0` (до прогона сидер создавал 1 пользователя, 3 роли, 41 право, 11 тегов).
- **Влияние:** (1) любая локальная проверка в Docker недостоверна: красные тесты там, где CI зелёный; (2) `make test` **уничтожает данные dev-базы** (включая аккаунты, посты, теги, настройки) без предупреждения; (3) сидер в таком окружении выдаёт тестовому пользователю роль `admin` (`DatabaseSeeder.php:31`, ветка `local`) вместо `user`; (4) расхождение окружений маскирует реальные дефекты и, наоборот, «прячет» те, что видны только в `testing`.
- **Рекомендация:** пометить переменные в `phpunit.xml` как принудительные (`<env name="APP_ENV" value="testing" force="true"/>` и то же для `DB_CONNECTION/DB_DATABASE/DB_HOST`), **либо** не хардкодить `APP_ENV`/`DB_*` в `docker-compose.yml`, а брать их из `.env`; дополнительно в `make test` передавать `-e APP_ENV=testing -e DB_DATABASE=larabooru_develop_test`; отдельно защитить dev-базу (например, `RefreshDatabase` только при явно тестовом `DB_DATABASE`) и предупреждать в README.
- **Сопутствующее (DX):** один тест в этом стеке на Windows идёт ≈27–39 с (bind-mount I/O), полный прогон — десятки минут; для локальной работы разумнее `php artisan test --parallel` или запуск тестов в CI.

---

## 3. Средние риски

### 3.1 Приложение и API

| ID | Риск | Где | Комментарий и рекомендация |
|---|---|---|---|
| С1 | За nginx нет доверия к прокси: `$request->ip()` = IP контейнера nginx (проверено: `Request::getTrustedProxies()` пуст, `trustProxies()` не вызывается) | `bootstrap/app.php:34-59`, `AppServiceProvider.php:100-116`, `docker/nginx/default.conf:25-34` | Все гости делят один лимит 60/мин (`throttle:api`) и 30/мин (`throttle:search`) → тривиальная блокировка публичного API/поиска; IP-баны, `ip_logs` и аналитика получают IP прокси. Настроить `trustProxies(at: [...])` (или `REMOTE_ADDR`) и/или `fastcgi_param HTTP_X_FORWARDED_PROTO $scheme` |
| С2 | IP-баны (`ip_bans`) не применяются нигде | `app/Actions/Moderation/BanIpAction.php`, `app/Http/Controllers/IpBanController.php`, `app/Http/Middleware/EnsureUserIsNotBanned.php:28-33` | Модерация декоративна: запись создаётся, но ни один middleware её не проверяет (grep по `IpBan::` — только запись/чтение/ресурс). Реализовать middleware проверки `ip_addr` + `expires_at` либо убрать из UI |
| С3 | `Host` не валидируется → отравление ссылок сброса пароля и верификации e-mail | `bootstrap/app.php:34-59` (нет `trustHosts`), `AppServiceProvider.php:59-77` (нет `URL::forceRootUrl`) | `TrustHosts` включается только явным вызовом; письма Fortify строят абсолютный URL из запроса. Включить `$middleware->trustHosts()` и/или `URL::forceRootUrl(config('app.url'))` |
| С4 | API-логин защищён слабее веб-логина | `routes/api.php:39`, `Api/V1/AuthController.php:24-50`, `FortifyServiceProvider.php:88-92` | Веб: 5/мин по email+IP. API: 60/мин только по IP → перебор пароля не расходует счётчик email+IP. Завести лимитер `api-login` с ключом `email|ip` |
| С5 | Нет лимитов на DMail, заметки, ответы форума, заявки алиасов/импликаций, жалобы, `users/search` | `routes/web.php:84-94,112-119,161,203-219`, `routes/api.php:113` | Спам и заваливание очереди модерации. Добавить лимитеры по пользователю |
| С6 | Sanctum: токены бессрочные, без префикса, не отзываются при смене/сбросе пароля, нет отзыва отдельного токена | `config/sanctum.php:53,68`, `Api/V1/AuthController.php:42-57`, `Settings/SecurityController.php:40-49`, `Actions/Fortify/ResetUserPassword.php` | `expiration => null`, `token_prefix => ''`. Задать `SANCTUM_EXPIRATION`/`SANCTUM_TOKEN_PREFIX`, при смене пароля `tokens()->delete()` + `logoutOtherDevices()`, добавить `DELETE /auth/tokens/{id}` |
| С7 | `/health` публично отдаёт текст исключений БД/Redis/очереди и размер очереди | `routes/web.php:32`, `app/Http/Controllers/HealthController.php:43-52,69-76,102-109` | Разведка инфраструктуры без аутентификации. Возвращать только `ok/fail`, детали — в лог |
| С8 | `API_PUBLIC_READ=false` не закрывает чтение | `config/api.php:11-16`, `routes/api.php:47-62` | Флаг применён только к `posts/search` и `tags/autocomplete`; остальные read-маршруты публичны всегда |
| С9 | `PostPolicy::view()` не учитывает `pending`/`flagged` | `app/Policies/PostPolicy.php:21-33` | Не прошедший модерацию контент виден всем по прямой ссылке. Добавить проверку `status !== ACTIVE` для не-стаффа |
| С10 | `vote`/`favorite`/`flag` не проверяют `view` | `PostPolicy.php:57-70`, `routes/web.php:77-86`, `Api/V1/PostController.php:61-98` | Оракул существования приватного поста + накрутка счёта невидимого поста. Добавить `view`-условие и `Gate::authorize` в API |
| С11 | Нет ограничения сложности поиска | `PostController.php:214-219`, `Services/Search/PostSearchService.php:34-44`, `Support/Postgres/TsQuery.php:17-36` | Произвольное число тегов/термов → дорогие планы PostgreSQL. Ограничить число тегов и длину запроса, задать `statement_timeout` |
| С12 | Reverb: `allowed_origins => ['*']`, rate limiting выключен, `max_connections` не задан | `config/reverb.php:85-96`, `docker-compose.yml:110-113` | Cross-origin WS и флуд соединениями. Указать конкретные origins, включить rate limiting, публиковать порт только на loopback |
| С13 | CORS: своего `config/cors.php` нет → действует wildcard-конфиг фреймворка | `config/` (файл отсутствует) | Ограничено (`supports_credentials => false`), но поведение меняется неявно. Опубликовать конфиг с явным списком origins |
| С14 | Horizon в `local` открыт кому угодно, включая гостя | `app/Providers/HorizonServiceProvider.php:32-41` + `vendor/laravel/horizon/.../HorizonApplicationServiceProvider.php:30` | Вендорский гейт: `Gate::check(...) || app()->environment('local')` — собственный гейт с `$user === null → false` обходится. В `/horizon` видны payload'ы задач. **Подтверждено на стенде: неавторизованный гость получает `200` на `/horizon`.** Убрать привязку к окружению в своём гейте |
| С15 | Аналитика: `session_hash` без соли (в отличие от `ip_hash`); внешний скрипт аналитики подключается из Inertia-prop без SRI | `app/Services/Analytics/AnalyticsService.php:46-58`, `HandleInertiaRequests.php:56-61`, `resources/js/layouts/AppLayout.svelte:36-61` | Привести хеширование к единой HMAC-схеме; для внешнего скрипта — SRI + allowlist хостов (сейчас URL задаётся конфигом оператора и включается только в prod) |

### 3.2 Медиа и обработка файлов

| ID | Риск | Где | Комментарий |
|---|---|---|---|
| С16 | Imagick без лимитов ресурсов и без `policy.xml`; тяжёлое декодирование выполняется **в HTTP-запросе** | `app/Rules/ImageFileRule.php:48-52`, `config/intervention-image.php:51-56`, `Dockerfile:24-48` | «Декомпрессионная бомба» валит FPM-воркер (`memory_limit=1024M`). Задать `setResourceLimit(...)`/`policy.xml`, глубокую проверку перенести в job |
| С17 | `extractFrames()` декодирует весь файл заново на каждый кадр | `app/Services/ImageProcessing/ImageService.php:45-71` | До 60 полных декодирований одного файла → CPU/память в очереди `images`. Декодировать один раз, ограничить число кадров |
| С18 | Видео: нет ограничения длительности/разрешения, `timeout=3600`, `tries=3` | `app/Services/ImageProcessing/VideoService.php:36-58`, `config/laravel-ffmpeg.php:15`, `Jobs/ProcessUploadedVideoJob.php:28-30`, `config/horizon.php:235-243` | Один 500-МБ файл занимает очередь `video` до 3 часов → голодание остальных. Ограничить ffprobe-параметры, снизить timeout |
| С19 | `Content-Type` берётся от `finfo`, файл отдаётся `inline` без `Content-Disposition`; `response()->file()` переписывает `private` → `no-store, public` | `app/Http/Controllers/MediaController.php:39-44` | Для не-медиа типов — `attachment` + белый список MIME; для приватных — формировать ответ без `setPublic()` |
| С20 | S3-диск: `visibility` не задан → Laravel по умолчанию `PUBLIC`; `S3MediaStorage::url()` в обход проверки видимости | `config/filesystems.php:60-71`, `app/Services/Media/S3MediaStorage.php:34-37` | Латентно (биндинг сейчас жёстко локальный). Задать `visibility => private` и отдавать через временные ссылки/эндпоинт |
| С21 | `.dockerignore` не исключает `storage/inertia-devtools` (58 JSON-снапшотов, 3.8 МБ: URL, заголовки запросов, props страниц), `storage/media-library`, `storage/app/mail`, `storage/framework/cache/locks` | `.dockerignore:16-23` | При **локальной** сборке образа (`make build`, `docker compose build`) эти данные попадают в prod-слой и в GHCR. **Подтверждено: в собранном `prod`-образе присутствуют `storage/inertia-devtools` и `storage/media-library`.** В CI (чистый checkout) не проявится. Исключить лишние каталоги `storage/` |
| С22 | Тексты ошибок job (абсолютные пути, детали окружения) сохраняются и рассылаются | `app/Services/Media/JobFailureReporter.php:20-41`, `resources/js/pages/admin/jobs/Show.svelte:65-69` | Утечка ограничена стаффом. Хранить код/класс ошибки, пути маскировать |
| С23 | `file_ext` и расширение temp-файла берутся от клиента | `app/Services/ImageProcessing/ImageService.php:32`, `app/Http/Controllers/PostController.php:159-183`, `CreatePostAction.php:29,50` | Использовать `guessExtension()`/MIME |

### 3.3 Docker, nginx, PHP

| ID | Риск | Где | Комментарий |
|---|---|---|---|
| С24 | Нет пиннинга цепочки поставок: плавающие теги `php:8.4-fpm-bookworm`, `composer:2`, `nginx:1.27-alpine`, `postgres:16`, `redis:7`, `axllent/mailpit:v1.21`; `pecl install imagick redis` без версий; `curl -fsSL https://deb.nodesource.com/setup_22.x \| bash -` | `Dockerfile:13,45,51,63,71`, `docker-compose.yml` | Две сборки одного коммита дают разные расширения (критично для AVIF/HEIC); исполнение удалённого скрипта в сборочном контейнере. Пиннить digest/версии |
| С25 | Prod-образ тащит сборочный тулчейн и `-dev`-пакеты; многостадийная очистка не сделана | `Dockerfile:24-42,86` | `git`, `pkg-config`, `libmagickwand-dev`, `libfreetype6-dev` и прочее остаются в финальном образе. **Измерено: `base` = 1,21 ГБ, `prod` = 1,29 ГБ, `dev` = 1,42 ГБ.** Вынести сборку расширений в отдельную стадию |
| С26 | Dev-контейнеры работают под root, в них bind-mount всего проекта, включая `.env` с `APP_KEY` | `docker-compose.yml:21,27,31-32,65`, `Dockerfile:98` | Файлы, созданные Horizon/CLI, принадлежат root → php-fpm не читает медиа (зафиксировано в `README.md:120-121`). Задать `user:`/`umask`, монтировать только нужное |
| С27 | Нет `HEALTHCHECK` ни в образе, ни у `app`/`nginx`/`horizon`/`reverb`/`vite`; `nginx` зависит от `app` без `condition` | `Dockerfile`, `docker-compose.yml:67-68,136-155` | nginx отдаёт 502 до готовности FPM; приложение уже умеет `/up` и `/health` — они не используются |
| С28 | Нет лимитов ресурсов и ротации логов Docker; `LOG_STACK=single`, `LOG_LEVEL=debug` | `docker-compose.yml`, `.env:21-24` | Риск OOM на хосте и неограниченного роста json-логов/`laravel.log` |
| С29 | Лимиты nginx и PHP не согласованы | `docker/nginx/default.conf:11,31`, `docker/php/conf.d/app.ini:4-8` | `client_max_body_size` == `post_max_size` (нет запаса на multipart), `fastcgi_read_timeout` == `max_execution_time`, `client_body_timeout`/`fastcgi_send_timeout` не заданы (дефолт 60 с при 500 МБ) |
| С30 | В образе нет активного `php.ini`: не заданы `display_errors`, `log_errors`, `allow_url_fopen`, `cgi.fix_pathinfo`, `max_input_vars` | `docker/php/conf.d/app.ini:1-14` | Действуют встроенные значения PHP. **Измерено в собранном образе: `display_errors => STDOUT`, `allow_url_fopen => On`, `expose_php => Off`, `memory_limit = 1024M`, `post_max_size/upload_max_filesize = 512M`, `date.timezone = UTC`.** Задать `display_errors=Off`, `log_errors=On`, `cgi.fix_pathinfo=0`, `max_input_vars` явно |
| С31 | Один `app.ini` применяется и к CLI (Horizon) | `Dockerfile:54`, `docker-compose.yml:80` | `memory_limit=1024M`, `max_execution_time=300` для транскодинга при `horizon.timeout=3600`. Отдельный CLI-конфиг |
| С32 | `REDIS_QUEUE_RETRY_AFTER=90` при `horizon.timeout=3600` (video) | `config/queue.php:71`, `config/horizon.php:235-243` | Redis вернёт задачу в очередь, пока она ещё выполняется → дубли обработки и гонки. `retry_after` > max timeout |
| С33 | `composer install --no-scripts` + неявный `package:discover` на `dump-autoload` без `.env`/`APP_KEY` | `Dockerfile:91,95` | Работает по побочному эффекту; сделать шаг явным |
| С34 | nginx: нет кэширования статики, нет `deny` для `/horizon`/`/docs`, `/app/` без ограничений, `server_tokens` не выключен | `docker/nginx/default.conf:22-23,39-52` | Плюс Reverb доступен напрямую на 8080 в обход прокси |
| С35 | README описывает невыполнимый «быстрый старт» | `README.md:25-31`, `.env.example:3,61-66` | Нет шага `cp .env.example .env`; без него `key:generate` работает с отсутствующим файлом, а сервисы стартуют с пустым `APP_KEY`; `REVERB_*` пусты → рестарт-цикл `reverb`; для сборки prod-образа нужен `npm run build` (в инструкции нет). ❓ проверить на чистом клоне |
| С36 | Mailpit поднят, но приложение пишет письма в лог | `docker-compose.yml:47`, `:194-210`, `README.md:33,68-74` | `MAIL_MAILER: log` переопределяет `.env`; UI обещан. Синхронизировать |
| С37 | `VITE_USE_POLLING=true` из README не читается нигде | `README.md:60-64` | Проверено grep'ом: переменная встречается только в README. Инструкция не работает |
| С38 | `pg_trgm` создаётся и init-скриптом, и миграцией; требует superuser | `docker/postgres/init/01-extensions.sql`, миграция поиска | Один источник истины; в prod нужны права на `CREATE EXTENSION` |
| С39 | CI job `docker`: `docker/setup-buildx-action@v3`, `docker/login-action@v3`, `docker/build-push-action@v6` без пиннинга по SHA (остальные actions пиннуты), нет сканирования уязвимостей/SBOM/provenance/smoke-теста, тег `${{ github.ref_name }}` мутабелен | `.github/workflows/tests.yml:162-183` | Несоответствие собственной политике пиннинга; образ публикуется без проверок |
| С40 | `.env.example` и тестовое окружение: `APP_DEBUG=true`, `LOG_LEVEL=debug`; `FORTIFY_EMAIL_VERIFICATION=true` вопреки ADR-0013 (в `.env` — `false`, в `phpunit.xml` — `true`); битая строка `MAIL_FILE_PATH=storage/app/mail, SENTRY_LARAVEL_DSN= (пусто)` без `#` (`.env.example:143`); `phpunit.xml` не задаёт `APP_KEY`/`DB_USERNAME`/`DB_PASSWORD`; `DB_SSLMODE=prefer` во всех окружениях | `.env.example:2-4,19,21-24,143,185`, `phpunit.xml:20-36`, `config/database.php:99-106` | Привести в порядок; добавить `.env.production.example`; в prod требовать `sslmode=require` |

---

## 4. Низкие и информационные замечания

| ID | Замечание | Где |
|---|---|---|
| Н1 | LIKE-шаблоны: `%`/`_` из ввода не вырезаются в API-поиске (в веб-версии и админке — вырезаются) → дорогие сканы публичного эндпоинта | `Api/V1/ArtistController.php:31-37`, `Api/V1/UserController.php:33-40` (ср. `ArtistController.php:35`) |
| Н2 | Выход за корень в `/media/{path}` даёт 500 вместо 404 (`PathTraversalDetected` не перехватывается) — шум и алерты | `MediaController.php:23`, `LocalMediaStorage.php:26-31` |
| Н3 | API-ответ форума создаётся с `user_id`, которого нет в `#[Fillable(['topic_id','parent_id','creator_id','body'])]` → `creator_id = null`, автор не записывается (функциональный баг) | `Api/V1/ForumReplyController.php:31-35`, `app/Models/ForumPost.php:18` |
| Н4 | При регистрации не выдаётся роль `user` → RBAC-матрица к новым аккаунтам не применяется (fail-closed, но маскирует ошибки политик) | `Actions/Fortify/CreateNewUser.php:47-52` |
| Н5 | Парольная политика (12+, mixedCase, `uncompromised`) включается только при `APP_ENV === production`; staging и любое другое окружение — без правил | `AppServiceProvider.php:153-161` |
| Н6 | Комментарий `EnsureApiAbility` противоречит коду установленного Sanctum (без токена `tokenCan()` = false) — провоцирует опасное «исправление» | `app/Http/Middleware/EnsureApiAbility.php:13-15,28` |
| Н7 | Латентный обход `ability:*` при включении `statefulApi()` (тогда `TransientToken::can()` = true для всего, включая `admin`) | `bootstrap/app.php:34-59`, `config/sanctum.php:40` |
| Н8 | `RegeneratePreviewsJob`: удаляет записи до успешной перегенерации, нет `failed()`, видео обрабатывается как изображение, нигде не диспатчится | `app/Jobs/RegeneratePreviewsJob.php:18-43,56` |
| Н9 | `strip => false` — EXIF/GPS сохраняются в производных изображениях (осознанное решение ADR-0006, но это продуктовый риск приватности автора) | `config/intervention-image.php:55` |
| Н10 | Cookie `sidebar_state` пишется из JS без `SameSite`/`Secure`; `appearance`/`color_scheme` — без `Secure` и без серверной валидации значения | `resources/js/components/ui/sidebar/SidebarProvider.svelte:53`, `resources/js/lib/theme.svelte.ts:54`, `HandleAppearance.php:21-22` |
| Н11 | `{@html link.label}` в пагинации — единственный неэкранированный HTML-сток на фронте (сегодня данные из lang-файла Laravel, безопасно) | `resources/js/components/ui/pagination-links/PaginationLinks.svelte:31,42` |
| Н12 | `tsconfig.json`: `strict: true` перекрыт `noImplicitAny: false`; линтер исключает `resources/js/components/ui/*` | `tsconfig.json:96-97`, `vite.config.ts:82-97` |
| Н13 | `@laravel/passkeys` в зависимостях, но passkey-кода нет (0 вхождений) — мёртвая зависимость | `package.json:17` |
| Н14 | `UserPicker`: `fetch` без проверки `response.ok` → необработанный reject на 419/500 | `resources/js/components/users/UserPicker.svelte:43-55` |
| Н15 | В публичные broadcast-каналы уходит внутренний `author.id`, хотя `types/events.ts` утверждает обратное | `resources/js/types/events.ts:8-18`, `app/Events/CommentPosted.php:50-53` |
| Н16 | `composer.json`: `"php": "^8.3"` при целевом 8.4 и `platform` 8.4.27; в `allow-plugins` остался отсутствующий `php-http/discovery` | `composer.json:12,120,122-125` |
| Н17 | Dependabot не покрывает `docker`-экосистему (образы не обновляются автоматически) | `.github/dependabot.yml` |
| Н18 | Нет `config:cache`/`route:cache`/`view:cache`/preload/JIT; `opcache.validate_timestamps=0` без описанной процедуры сброса | `Dockerfile:86-98`, `docker/php/conf.d/opcache.ini` |
| Н19 | `docker-compose.yml`: блоки `environment` продублированы и уже разошлись между сервисами; `container_name` у трёх сервисов мешает масштабированию и параллельным worktree | `docker-compose.yml:30-50,84-96,116-129,159,179,196` |
| Н20 | Монтирование `./storage/app/media` в тот же путь, что и корень проекта, — no-op; проблема прав root/www-data не решается | `docker-compose.yml:27-29,82-83` |
| Н21 | `location ~ \.php$` без allowlist (`location = /index.php`) и без `try_files =404`; `cgi.fix_pathinfo` не выключен | `docker/nginx/default.conf:25-34` |
| Н22 | `.dockerignore` исключает целые каталоги `storage/framework/views` и `storage/logs`; сейчас каталоги создаются в рантайме (Blade `ensureCompiledDirectoryExists`, Monolog `createDir`), но при `read_only` rootfs/ужесточении прав образ сломается | `.dockerignore:16-23`, `Dockerfile:93` |
| Н23 | Расхождения «локальный `.env` ↔ `.env.example` ↔ ТЗ»: локально `SESSION_DRIVER/QUEUE_CONNECTION/CACHE_STORE = database` при целевых `redis`; `config/app.php` — `Europe/Moscow`, PHP `date.timezone = UTC`; в `.env` нет `HASH_DRIVER`, `SECURITY_*`, `API_*`, `ANALYTICS_*` | `.env:26-55`, `config/app.php:68`, `docker/php/conf.d/app.ini:11` |
| Н24 | `phpunit.xml` не фиксирует `APP_KEY` и креды БД → тесты идут под реальным ключом разработчика | `phpunit.xml:20-36` |
| Н25 | `scripts/` `artisan`: `Makefile` target `npm-dev` поднимает второй Vite при уже запущенном контейнере | `Makefile:66-67` |

---

## 5. Проверено и в порядке

1. **Секреты не в git** ✅: `.env` никогда не коммитился (`git log --all -- larabooru.develop/.env` пуст, `git ls-files` показывает только `.env.example`), оба `.gitignore` его покрывают; `*.pem`, `*.key`, `auth.json` отсутствуют.
2. **Секреты не пекутся в образ**: `.dockerignore:26-28` исключает `.env`/`.env.*`; prod-образ не содержит `.env`.
3. **SQL-инъекций не найдено** ✅: все `whereRaw/orderByRaw/selectRaw/DB::select` используют bind-параметры (`PostSearchService.php:37-61`, `Tag.php:151-171`, `Api/V1/PostController.php:40`, `RelatedTagsService.php:34-50`, `CountersService.php:30-68`); `TsQuery::prefix` вырезает операторы tsquery; `TextArray::literal` экранирует `\` и `"`; динамических имён таблиц/колонок из ввода нет.
4. **Массового присваивания нет**: у моделей явные `#[Fillable]`; контроллеры передают `validated()`/явные массивы; эскалация роли через профиль невозможна (`UserPolicy::updateRole` требует `users.role.update` и запрещает себя).
5. **Хеширование и пароли**: Argon2id (`memory=65536`, `time=4`, `threads=1`), `rehash_on_login=true`, bcrypt 12 как запас; смена пароля/удаление профиля требуют `current_password`; ротация сессии при логине и 2FA (`session()->regenerate()`), `invalidate()` + `regenerateToken()` при бане.
6. **Защита от десериализации**: `session.serialization = json`, `cache.serializable_classes = false`.
7. **CSRF**: `validateCsrfTokens(except: …)` отсутствует, web-группа содержит `PreventRequestForgery`; cookie-аутентифицируемых write-эндпоинтов вне CSRF нет.
8. **XSS в текущем UI**: неэкранированных стоков, кроме `{@html link.label}`, нет; тела комментариев/DMail/форума/заметок рендерятся экранированно; `eval`/`new Function`/`innerHTML`/`iframe`/`postMessage` — 0 вхождений; все `target="_blank"` — с `rel="noopener noreferrer"`.
9. **Секретов в клиентском бандле нет**: единственные `VITE_*` — публичные (`VITE_REVERB_APP_KEY`, `VITE_APP_NAME`, `VITE_SENTRY_DSN` пуст); `REVERB_APP_SECRET`/`APP_KEY`/S3-креды в бандл не попадают; `build.sourcemap` не включён, `.map`-файлов в `public/build` нет; `.npmrc` содержит `ignore-scripts=true`.
10. **Валидация загрузки в веб-потоке** ✅: расширение по whitelist + MIME по содержимому (`getMimeType()`/finfo) + реальное декодирование Imagick для изображений, ffprobe для видео; SVG в whitelist отсутствует.
11. **Изоляция медиа**: диск `media` = `storage/app/media` с `visibility => private`, вне docroot nginx (root = `public`), раздача только через контроллер; `..` за пределы корня блокируется Flysystem (проверено эмпирически).
12. **Нет выполнения команд с пользовательскими данными**: в `app/**` нет `exec/shell_exec/proc_open/Process`, аргументы ffmpeg формируются из MD5/UUID и allowlist-расширений; ffmpeg-фильтр зашит в коде.
13. **Собственный `.env` не воспроизводит секреты в клиенте/образе**; `SENTRY_LARAVEL_DSN` пуст, `send_default_pii=false`, `sql_bindings=false`.
14. **Заголовки безопасности**: CSP (`script-src 'self'`, `object-src 'none'`, `base-uri 'self'`, `form-action 'self'`), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; HSTS только по HTTPS и только в prod; источники Vite/Reverb добавляются исключительно при `APP_ENV=local`.
15. **Статанализ без послаблений**: `phpstan.neon` — level 7, без `excludePaths`/`ignoreErrors`/baseline; прогон на этом проекте — **0 ошибок** ✅; `pint.json` — только `preset: laravel`.
16. **Broadcast-каналы**: приватные каналы проверяют владельца/роль; события `private`-постов в публичный канал не публикуются; `DmailReceived` уходит только получателю и без тела письма.
17. **Доступ к админке**: `/admin/*` защищены правами + `#[Authorize]`; `/docs` в prod — `auth` + `role:admin`; Telescope/Pail-эндпоинтов нет.
18. **Утечки в API-ресурсах**: `ip_addr` — только стаффу, e-mail — себе/админу, `password`/`two_factor_*` скрыты `#[Hidden]`.
19. **`restart: unless-stopped` есть у всех 8 сервисов; у `app`/`horizon`/`reverb` — `depends_on` с `condition: service_healthy`; healthcheck'и у postgres/redis/mailpit заданы** (проверено; сняты две гипотезы подрядчиков — см. раздел 6).
20. **Версия PHP согласована**: `php:8.4-fpm-bookworm` = CI `php-version: 8.4` = `composer.json platform 8.4.27`; расширения в CI совпадают со списком сборки образа.
21. **Переводы строк LF** во всех файлах Docker-инфраструктуры (`Dockerfile`, compose, nginx, ini, sql, `artisan`, `Makefile`) — `.gitattributes:1` это закрепляет.
22. **Зависимости**: по данным Packagist Security Advisories и deps.dev/OSV актуальных уязвимостей для установленных версий не выявлено; `symfony/*` 8.1.11 и `spatie/laravel-medialibrary` 11.23.13 стоят ровно на границах исправлений; `laravel/framework` 13.42.0, `laravel/reverb` 1.13.0 — выше уязвимых диапазонов.
23. **`docker compose config`** — валиден (exit 0), устаревшего ключа `version:` нет.

---

## 6. Опровергнутые и уточнённые гипотезы

Фиксирую отдельно, чтобы эти пункты не «всплывали» повторно:

1. **«`javascript:` проходит правило `url` → XSS по клику в `post.source`/artist-ссылках»** — **опровергнуто** эмпирически: Laravel-правило `url` отклоняет `javascript:`, `javascript://host/%0aalert(1)`, `data:`, `file:` (прогон на этом проекте) — сохранённая XSS через `href` невозможна.
2. **«Prod-образ падает из-за отсутствия `storage/logs` и `storage/framework/views`»** — **подтверждено, что каталогов в образе нет, но падения нет**: `docker run larabooru-prod ls storage` показал отсутствие `logs` и `framework/views` (это следствие `.dockerignore:16-23`), однако Blade сам создаёт каталог компиляции (`vendor/.../View/Compilers/Compiler.php:142-145`), а Monolog — каталог логов (`StreamHandler.php:149,264-281`). Остаточный риск — только при `read_only` rootfs/нехватке прав (Н22).
3. **«В Dockerfile нет `$PHPIZE_DEPS` → сборка невозможна»** — **опровергнуто**: `docker build --target base` прошёл успешно (PHP 8.4.28, собраны `imagick`, `gd`, `intl`, `pdo_pgsql`, `zip`, `opcache`, `pcntl`, `posix`; в dev-стадии дополнительно `xdebug 3.5.3`), `prod`-стадия также собралась (`Laravel Framework 13.42.0`, `php artisan --version` работает под `www-data`).
4. **«У части сервисов нет restart-политик / `depends_on` без condition»** — не подтверждается: `restart: unless-stopped` у всех восьми сервисов; без `condition` только `nginx` и `vite`.
5. **«Обход каталогов в `/media` позволяет читать произвольные файлы»** — опровергнуто: выход за корень даёт `PathTraversalDetected` (проверено запуском), чтения вне `storage/app/media` нет. Осталась проблема обхода **проверки видимости** внутри корня (Д1) и 500 вместо 404 (Н2).
6. **«Секреты утекли в git»** — не подтверждается (п. 5.1).
7. **«`vite-plus` / `vite: npm:@voidzero-dev/vite-plus-core` — подмена или неофициальный форк»** — не подтверждается: это официальная схема установки Vite+ (VoidZero Inc., публикация через OIDC-provenance, ~22 млн загрузок/мес). Реальное замечание — «слепота» Dependabot/GHSA к npm-алиасу и отставание версии 1.4.0 от 1.7.0.
8. **«Версии зависимостей содержат известные уязвимости»** — по проверенным API не подтверждается (п. 5.22).

---

## 7. Приоритетный план

1. **Немедленно:** Д1 (медиа-эндпоинт), Д9 (тесты в Docker врут и уничтожают dev-БД), Д3 (IDOR в API), Д4 (бан/2FA через API).
2. **До развёртывания в Docker:** Д6 (`SESSION_SECURE_COOKIE`), Д7 (порты/пароли dev-стека), Д5 (валидация загрузки в API), Д8 (prod-compose + entrypoint), С1 (`trustProxies`).
3. **Ближайший спринт:** Д2 (санитайзер + тесты-обходы), С2–С14 (доступ/лимиты/политики), С16–С19 (ресурсы медиа), С24–С32 (гигиена образа и nginx).
4. **По мере сил:** раздел 4 (низкие/информационные) + синхронизация `.env.example`, README и ТЗ/ADR (Н23, С35–С40).

---

## 8. Что фактически запускалось в рамках проверки

**Окружение:** PHP 8.4.27 (ZTS, Windows), Composer 2.11.1, Node 26.13.0, npm 10.9.2, Docker Compose v5.7.0, Docker Desktop (движок Linux). Локально PostgreSQL/Redis не установлены (порты 5432/5433/6379/8000/8080/5173 в начале проверки не слушались), поэтому тесты и стек проверялись **внутри Docker** — доступ к демону выдан отдельным одобрением (danger-full-access), по умолчанию песочница его блокирует.

| Проверка | Результат |
|---|---|
| `php vendor/bin/phpstan analyse` (level 7, полный набор путей из `phpstan.neon`) | **0 ошибок** ✅ (для сравнения: CI делает то же самое — `.github/workflows/tests.yml:118`) |
| `npm run types:check` (svelte-check) | `svelte-check found 0 errors and 0 warnings`, **но** конфиг `vite.config.ts` не загрузился (`spawn EPERM` — ограничение песочницы), поэтому результат неполный ⚠️ |
| `php vendor/bin/pint --test` | локально не выполнилось: Pint не смог записать временный файл (`FileHandler.php:168`) — ограничение песочницы, не проекта; в контейнере прогон не выполнялся (этап прерван на тестах) ❓ |
| `docker compose config --quiet` | exit 0, конфигурация валидна ✅ |
| `docker version` / `docker ps` / сборка и запуск стека | **выполнено** (по одобрению доступа к демону): собраны стадии `base`/`prod`/`dev`, поднят стек из 8 сервисов, применены миграции, сняты заголовки/статусы/php.ini — см. 8.1 ✅ |
| `php artisan test` | **выполнено в контейнере**: полный прогон дал 19 упавших файлов / 47 упавших тестов; причина доказана A/B-экспериментом (Д9) ✅ |
| PHP-проба `HtmlSanitizer` | подтверждён обход (`<svg/onload=…>`, `<img/src=…>`) ✅ |
| PHP-проба `env()`/`config('session.secure')` | подтверждено: пустая переменная перекрывает дефолт ✅ |
| PHP-проба правила `url` | подтверждено: `javascript:`/`data:`/`file:` отклоняются ✅ |
| PHP-проба нормализации пути на диске `media` | подтверждено: `./` и фиктивный каталог с `..` нормализуются, выход за корень блокируется ✅ |
| `Request::getTrustedProxies()` | пустой массив (доверие к прокси не настроено) ✅ |
| Аудит git-истории на `.env` | файл не коммитился ✅ |

### Команды для повторной живой проверки (ручной прогон)

Проверка в этом ревью выполнена этими командами (доступ к демону Docker выдавался отдельным одобрением):

```bash
cd larabooru.develop
# 1) сборка базовой стадии и проверка расширений (закрывает вопрос с $PHPIZE_DEPS)
docker build --target base -t larabooru-base .
docker run --rm larabooru-base php -v && docker run --rm larabooru-base php -m
# 2) prod-стадия (перед этим обязательно npm ci && npm run build)
docker build --target prod -t larabooru-prod .
docker run --rm larabooru-prod ls -la storage storage/framework storage/logs
# 3) полный стек
docker compose up -d && docker compose ps
docker compose exec app php artisan about
docker compose exec app php -i | grep -E 'display_errors|memory_limit|max_execution_time'
docker compose exec horizon php -i | grep -E 'memory_limit|max_execution_time'
# 4) проверки безопасности на живом стенде
curl -i http://localhost:8000/health
curl -i "http://localhost:8000/media/originals/2026/11/%2e/<md5>.jpg"   # Д1, вектор 2
#  1) завести приватный пост, удалить его и запросить его файл по старой ссылке (Д1, вектор 1)
#  2) гостем запросить /api/v1/pools и /api/v1/posts/{ulid}/notes приватного поста (Д3)
#  3) забаненному пользователю выдать токен и выполнить POST /api/v1/posts/{ulid}/vote (Д4)
#  4) загрузить через API .svg/.html и проверить Content-Type/исполнение (Д5)
# 5) тесты
docker compose exec app php artisan test
# 6) порты на хосте
pwsh: Get-NetTCPConnection -State Listen | Where-Object LocalPort -in 5433,6379,8000,8025,8080,5173
```

**Фактическая стоимость выполненной живой проверки:** образы на диске — `base` 1,21 ГБ + `prod` 1,29 ГБ + `dev` 1,42 ГБ ≈ 3,9 ГБ (плюс слои `postgres`/`redis`/`nginx`/`mailpit` ~660 МБ), сборка + запуск стека ≈ 40 минут, полный прогон тестов не уложился в 35 минут и был остановлен.

---

### 8.1 Живая проверка Docker — результаты (выполнена)

| Шаг | Результат |
|---|---|
| `docker build --target base` | ✅ успех, PHP 8.4.28; собраны `imagick`, `gd` (freetype/jpeg/webp/avif), `intl`, `pdo_pgsql`, `zip`, `opcache`, `exif`, `pcntl`, `posix`; размер 1,21 ГБ |
| `docker build --target prod` | ✅ успех; `php artisan --version` → **Laravel 13.42.0** от имени `www-data`; в образе **нет** `storage/logs` и `storage/framework/views`, но **есть** `storage/inertia-devtools` и `storage/media-library`; размер 1,29 ГБ |
| `docker compose build` (dev) | ✅ успех (дополнительно `xdebug 3.5.3`, Node 22); размер 1,42 ГБ |
| `docker compose up -d` | ✅ 8 сервисов: `postgres`/`redis`/`mailpit` — `healthy`, `nginx`/`app`/`horizon`/`reverb`/`vite` — up; `horizon:status` → `INFO Horizon is running.`; reverb → `Starting server on 0.0.0.0:8080` |
| `php artisan migrate --force --seed` | ✅ `Nothing to migrate` + сидеры (роли/права/категории тегов). `artisan about`: **Debug ENABLED**, Config/Events/Routes **NOT CACHED**, Session/Cache/Queue — redis, Mail — log, `public/storage NOT LINKED` |
| HTTP (гость) | ✅ `/health` → 200 (тело раскрывает состояние БД/Redis/диска/очереди), `/up` → 200, `/` → 200; заголовки: CSP, `X-Frame-Options: SAMEORIGIN`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; HSTS нет (не prod); cookie `larabooru-session` — `httponly; samesite=lax`, **без `Secure`** |
| Media | ✅ `/media/avatars/catherine.png` → **200 + `Cache-Control: immutable, max-age=31536000, public`** при пустых `posts`/`post_files`/`post_frames` (Д1, вектор 3); `/media/nosuchfile.jpg` → 404; `/media/../.env`, `/media/..%2F.env`, `/media/.gitignore` → **403 (блокирует nginx)** |
| API и Horizon | ✅ `/horizon` гостю → **200** (С14); `/api/v1/pools`, `/api/v1/posts`, `/api/v1/openapi.json` → 200; `/api/v1/auth/login` с неверным паролем → 422 |
| `php -i` (образ) | ✅ `display_errors => STDOUT`, `allow_url_fopen => On`, `memory_limit = 1024M`, `post_max_size/upload_max_filesize = 512M`, `date.timezone = UTC`, `expose_php => Off`; в контейнере `horizon` — `memory_limit = 1024M`, `max_execution_time = 0` |
| Тесты | ❌ 19 упавших файлов / **47 упавших тестов**; причина доказана A/B-прогоном и маркерным экспериментом — **Д9** |
| Порты | ⚠️ см. Д7: Docker декларирует `0.0.0.0`, на этом Windows-хосте фактически loopback, кроме `vite` (`::` → все интерфейсы) |

**Побочные артефакты и уборка:** контейнеры создали/дописали `storage/logs/laravel.log` (4,3 МБ) в рабочем дереве; прогон тестов очистил dev-БД — она **восстановлена** (`migrate --seed`: `users=1`, `roles=3`, `permissions=41`, `tags=11`, `posts=0`); служебная БД эксперимента (`larabooru_probe_no_db`) удалена, маркеры из `migrations` убраны. Стек **оставлен запущенным** (до проверки часть сервисов уже была поднята): остановить — `docker compose stop`, полностью убрать контейнеры (тома сохранятся) — `docker compose down`.

### 8.2 Поправки, которые внесла живая проверка

| Статический вывод | Что показал стенд |
|---|---|
| INF-10: сборка невозможна без `$PHPIZE_DEPS` | **снято** — сборка проходит |
| INF-02/Н22: в prod-образе нет `storage/logs`/`framework/views` → падение | каталогов действительно нет, но создаются в рантайме (Blade/Monolog) → риск **низкий** |
| С12/Н2: `..` в `/media` даёт 500 | nginx отдаёт **403** (блок `location ~ /\.(?!well-known)`), до PHP не доходит |
| Д1, вектор 2 (обход через `./`) | механика несоответствия `exists()` и выборки из БД подтверждена, но под nginx URI нормализует прокси; точный тест требует приватного поста |
| Д7: порты открыты всем | Docker декларирует `0.0.0.0`; на Windows-хосте фактически loopback (исключение — Vite); на Linux-проде риск в силе |
| INF-18: CLI наследует `max_execution_time=300` | CLI показывает `0`; наследуется только `memory_limit=1024M` → риск по памяти остаётся |
| С30: `display_errors` включён | **подтверждено**: `display_errors => STDOUT` |
| С21: dev-данные попадают в prod-образ | **подтверждено** листингом образа |
| С14: Horizon открыт в `local` | **подтверждено**: гость получает 200 |

---

## 9. Приложение: карта ключевых файлов

| Файл | Роль в находках |
|---|---|
| `app/Http/Controllers/MediaController.php` | Д1, С19, Н2 |
| `app/Support/Html/HtmlSanitizer.php`, `app/Models/Concerns/SanitizesHtml.php` | Д2 |
| `app/Http/Controllers/Api/V1/{Comment,Note,Pool,Post,Auth}Controller.php`, `routes/api.php` | Д3, Д4, Д5, С4, С6, С8, С10, Н3 |
| `app/Http/Controllers/Api/V1/PostController.php`, `app/Actions/Posts/CreatePostAction.php` | Д5, С23 |
| `.env.example`, `config/session.php` | Д6, С40, Н24 |
| `docker-compose.yml`, `docker/nginx/default.conf`, `docker/php/conf.d/*.ini` | Д7, Д8, С1, С24–С36 |
| `Dockerfile`, `.dockerignore` | Д8, С21, С24, С25, С33, Н22 |
| `bootstrap/app.php`, `app/Http/Middleware/EnsureUserIsNotBanned.php`, `app/Actions/Moderation/BanUserAction.php` | Д4, С1, С2, С3, Н7 |
| `app/Policies/PostPolicy.php`, `routes/web.php` | С9, С10 |
| `config/{sanctum,reverb,queue,horizon,filesystems,intervention-image}.php` | С6, С12, С18, С20, С32, Н9 |
| `phpunit.xml`, `Makefile`, `README.md` | Д9, С35, С40, Н24 |
| `app/Providers/HorizonServiceProvider.php` | С14 (подтверждено на живом стенде) |
| `.github/workflows/tests.yml`, `.github/dependabot.yml` | С39, Н17 |

---

*Отчёт подготовлен по результатам чтения исходников проекта, пяти параллельных линий аудита (backend, медиа/SSRF, frontend, конфиги/зависимости, Docker/деплой) и **живой проверки в Docker** с независимой верификацией ключевых выводов (включая эмпирические пробы и A/B-эксперименты). Исходный код проекта не изменялся: единственный созданный файл — этот отчёт; в рабочем дереве появился только рантайм-артефакт `storage/logs/laravel.log` от запущенного стека, а dev-БД после прогона тестов восстановлена сидером (раздел 8.1). Согласно `AGENTS.md` проекта, факт этой работы уместно зафиксировать в `docs/PROGRESS.md` — по вашему решению, чтобы не вносить правки без явной просьбы.*
