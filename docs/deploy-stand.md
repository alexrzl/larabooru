# Выкладка на стенд `lb.antipin.net`

> Стенд для проверки правок владельцем: VPS без Docker (`docs/dev-phase-12.md`).
> Скрипт — [`larabooru.develop/scripts/deploy-stand.sh`](../larabooru.develop/scripts/deploy-stand.sh).
> Журнал выкладок — в конце файла; состояние работ — `docs/PROGRESS.md`.

## 1. Что за контур

| Что | Значение |
|---|---|
| Адрес | `http://lb.antipin.net` (IP `195.208.94.21`), HTTPS пока нет |
| ОС | Ubuntu 26.04, 1 vCPU / 2 ГБ RAM / 20 ГБ SSD, **без Docker** |
| Код | git-репозиторий `/var/www/larabooru`, приложение (Laravel) — `/var/www/larabooru/larabooru.develop`, пользователь `www-data` |
| Стек | PHP-FPM 8.5, PostgreSQL 16, Redis 8, nginx, ImageMagick 7, ffmpeg |
| Процессы | Horizon и Reverb под supervisor, `schedule:run` по cron |
| Доступ к git | read-only deploy key `/root/.ssh/larabooru_deploy` |
| Бэкапы | `/var/backups/larabooru/` — `db-<ts>.dump`, `env-<ts>`, `prev-sha-<ts>`, `migrate-status-<ts>.log`, `deploy-<ts>.log` |
| Текущее состояние | код `60c0614` — **волны 0–31** (волна 31 — шаг 3 ревью 2026-12-12: `after_commit=true` для очередей, кэш/related-инвалидация после коммита; выложена 2026-12-13 09:35, smoke 8/8) |

## 2. Состав захода 2026-12-01 (волны 4–7) — ✅ выложено

| Волна | Содержание | Миграции |
|---|---|---|
| 4 | пагинация комментариев, `Inertia::defer` для шапки, N+1, индексы, `SidebarTagsBuilder`/`PostNeighborsService`, гибридный адрес поста, API v1 | **одна** — `2026_11_29_010000_add_sorting_indexes_to_posts` (индексы сортировки; данные не меняет) |
| 5 | runtime-конфиг Reverb (`<meta reverb-config>`), CSP, gzip (Docker), права, Docker-DX, `ASSET_URL`/`APP_VERSION` | нет |
| 6 | realtime e2e, адаптивная вёрстка по SPEC, тач-цели, плотность сайдбара | нет |
| 7 | плотность чипов и мгновенное применение отбора, страница `/notifications`, PHPStan-фикс | нет |

Миграция индексов была применена на стенде ещё в заходе `68484a2` (2026-11-29), поэтому
в заходе 2026-12-01 `migrate --force` ответил «Nothing to migrate», а индексы
`posts_score_id_index`, `posts_favorites_count_id_index`,
`posts_visibility_status_created_at_id_index` уже стоят. Новых переменных окружения
волны 4–7 не требуют. Скрипт сам проставил в `.env` `ASSET_URL=/` и
`APP_VERSION=25f2a11` (долг волны 5); до этого стенд жил без них.

## 3. Preflight (вручную, ~10 минут)

- [ ] Никто не выкладывает параллельно: `ls -l /var/lock/larabooru-deploy.lock` (блокировка у скрипта), `ps aux | grep deploy-stand`
- [ ] Место на диске ≥ 2 ГБ: `df -h /var/www` (скрипт проверит сам)
- [ ] `cd /var/www/larabooru && git status` — нет локальных правок кода (`.env` не в счёт)
- [ ] `supervisorctl status` — Horizon и Reverb `RUNNING`
- [ ] `.env` стенда: `APP_ENV=production`, `APP_KEY`, `DB_*`, `REDIS_*`, `REVERB_*`, `APP_URL=http://lb.antipin.net`, `SESSION_SECURE_COOKIE=false` (стенд на http — иначе вход не работает)
- [ ] Свежий бэкап делается скриптом; для репетиции — `--dry-run`, затем `--skip-backup` (без БД)
- [ ] Окно 3–6 минут: стенд в maintenance, `npm ci + build` на 2 ГБ — самая долгая часть
- [ ] Предупредить, если кто-то смотрит стенд в этот момент

## 4. Запуск

```bash
cd /var/www/larabooru

# 1) обновить скрипт из origin (git reset его же и перезапишет — поэтому копия в /root)
git fetch origin main
git show origin/main:larabooru.develop/scripts/deploy-stand.sh > /root/deploy-stand.sh
chmod 700 /root/deploy-stand.sh
```

> Скрипт сам копирует себя в `/root` и перезапускается оттуда, если запущен из клона:
> иначе `git reset --hard` оборвал бы выполнение на середине.

```bash
bash /root/deploy-stand.sh --dry-run   # 1) план без изменений
bash /root/deploy-stand.sh --help      # флаги
bash /root/deploy-stand.sh             # 2) выкладка origin/main
```

| Флаг | Смысл |
|---|---|
| `--dry-run` | печатает шаги, ничего не меняет |
| `--ref <sha\|ветка>` | выложить конкретный коммит (откат или воспроизведение) |
| `--skip-backup` | без `pg_dump` (только для репетиции) |
| `--skip-npm-ci` | не переустанавливать node_modules (если уже стоят) |

Переопределяемые переменные: `APP_DIR` (по умолчанию `/var/www/larabooru/larabooru.develop`;
если указать корень репозитория — скрипт сам спустится во вложенный каталог), `BRANCH`,
`TARGET_REF`, `BASE_URL`, `APP_USER`, `PHP_BIN`, `PHP_FPM_SERVICE`, `BACKUP_DIR`,
`KEEP_BACKUPS`, `NODE_HEAP_MB`, `REVERB_PROGRAM`, `HORIZON_PROGRAM`, `DEPLOY_KEY`.

## 5. Что делает скрипт

| Шаг | Действие | Проверка |
|---|---|---|
| 1 | preflight: root, каталоги, бинарники, место, `APP_ENV`, блокировка, `ls-remote` | падает до любых изменений |
| 2 | бэкап: `pg_dump -Fc` + `pg_restore --list`, `.env`, `prev-sha`, `migrate:status` | дамп непустой и читаемый |
| 3 | `artisan down --retry=60` → `git fetch` → `reset --hard` → `git clean` → восстановление каталогов каркаса | показывает старый/новый sha |
| 4 | `composer install --no-dev -o` (`COMPOSER_MEMORY_LIMIT=-1`) | код возврата |
| 5 | `npm ci` → `rm -rf public/build` → `npm run build` (`NODE_OPTIONS=1536`) | `public/build/manifest.json` непустой |
| 6 | `artisan migrate --force` | код возврата |
| 7 | `.env`: `ASSET_URL=/`, `APP_VERSION=<sha>` (идемпотентно) | значения в `.env` |
| 8 | `artisan optimize:clear` → `optimize` | код возврата |
| 9 | `chown/chmod` на `storage` и `bootstrap/cache`, `horizon:terminate`, `supervisorctl restart reverb`, `systemctl reload php8.5-fpm`, `artisan up` | каталоги на месте |
| 10 | smoke по `BASE_URL` (таблица ниже) + `version` из `/health` + `supervisorctl status` | любой не-код → exit 2 |

При любой ошибке: скрипт печатает инструкцию отката, путь к бэкапу БД и **снимает
maintenance-режим**, чтобы стенд не отдавал 503. Код возврата: `1` — сбой шага, `2` — smoke.

## 6. Проверка после выкладки

Автоматически (smoke в шаге 10):

| Путь | Ожидание |
|---|---|
| `/up` | 200 |
| `/health` | 200, `version` = новый sha |
| `/login` | 200 |
| `/posts` | 200 |
| `/notifications` | 302 (гость → вход) |
| `/api/v1/posts` | 200 |
| `/build/manifest.json` | 200 |
| `/media/nosuch.png` | 404 |

Вручную (5 минут):

1. Вход: `tester@larabooru.local` (роль user; пароль выдаётся отдельно и в
   репозитории не хранится, сменён 2026-12-06); админ —
   `admin@larabooru.local`, пароль у владельца. Учёток `raziel@example.com` /
   `test@example.com` на стенде **нет** — там другой сид (`admin@`, `mail@antipin.net`, `tester@`).
2. `/posts` — фильтр «Теги»: чип с ✕ внутри овала, снятие чипа сразу применяет отбор; высота
   поля = высоте `Рейтинг`/`Сортировка`.
3. Колокольчик → «Все уведомления» → `/notifications`: фильтр «Непрочитанные», «Отметить прочитанным».
4. Пост: комментарий появляется без F5 (realtime), соседи «Предыдущий/Следующий» работают.
5. Мобильный вид 375px: нет горизонтального скролла.
6. Read-only прогон вёрстки против стенда:
   `E2E_BASE_URL=http://lb.antipin.net npx playwright test tests/e2e/responsive.spec.ts`
   (спек только читает страницы; данные не создаёт).

Логи при проблемах:

```bash
tail -n 100 /var/backups/larabooru/deploy-<ts>.log     # шаги скрипта
tail -n 100 /var/www/larabooru/storage/logs/laravel.log
supervisorctl status
journalctl -u php8.5-fpm -n 50
```

## 7. Откат

1. **Код** — тем же скриптом на предыдущий коммит (бэкап БД при этом тоже снимется):
   ```bash
   bash /root/deploy-stand.sh --ref <prev-sha>
   ```
   Вручную то же самое: `git reset --hard <prev-sha>` → `composer install --no-dev -o` →
   `npm ci && npm run build` (`NODE_OPTIONS=1536`) → `artisan optimize` →
   `horizon:terminate` → `supervisorctl restart reverb` → `systemctl reload php8.5-fpm`.
2. **Миграции** — единственная новая миграция добавляет индексы
   (`add_sorting_indexes_to_posts`), данные не меняет; при откате кода индексы можно
   оставить (код их не замечает) или снять:
   `php artisan migrate:rollback --step=1`.
3. **`.env`** — вернуть из бэкапа: `cp -p /var/backups/larabooru/env-<ts> /var/www/larabooru/.env`
   (права `600`), затем `php artisan optimize:clear && php artisan optimize`.
4. **БД из дампа** — только если данные испорчены:
   `pg_restore --clean --if-exists -d <db> /var/backups/larabooru/db-<ts>.dump`
   (⚠ стирает текущее содержимое; перед этим сделайте свежий дамп).
5. После отката — тот же smoke и ручная проверка из §6.

## 8. Вне скрипта

- **gzip на VPS-nginx** (долг волны 5): в `server {}` —
  `gzip on; gzip_vary on; gzip_min_length 1024; gzip_types text/css application/javascript application/json image/svg+xml;`
  → `nginx -t && systemctl reload nginx`; проверка —
  `curl -H 'Accept-Encoding: gzip' -D - -o /dev/null http://lb.antipin.net/build/assets/<любой>.js | grep -i content-encoding`.
- **HTTPS (certbot)** — `TODO.md`, высокий приоритет: сертификат, редирект с HTTP,
  `APP_URL=https://…`, `SESSION_SECURE_COOKIE` не задавать (включится сам),
  `REVERB_ALLOWED_ORIGINS`.
- **Бэкапы медиа** (`storage/app/media`) — вне задачи стенда: `rsync` на отдельный диск.
- **Тесты на стенде** — см. §11: отдельное тестовое дерево и чанковый прогон
  (`scripts/stand-test-setup.sh` + `scripts/test-stand.sh`); прод-дерево,
  прод-vendor и прод-БД не затрагиваются.

## 9. Известные грабли

| Симптом | Причина / что делать |
|---|---|
| `npm run build` падает по памяти | 2 ГБ RAM; в скрипте `NODE_OPTIONS=--max-old-space-size=1536`, желателен swap |
| `npm run build` падает с `ConnectTimeoutError`/`ECONNRESET` | сетевой сбой во время сборки (Vite тянет что-то с внешнего хоста). `public/build` к этому моменту уже удалён → `/login` 500. Пересобрать `npm run build` **от root** и добить шаги вручную (`migrate`, `APP_VERSION`, `optimize`, `chown`, рестарты, `up`) или повторить скрипт |
| `EACCES: permission denied, open 'node_modules/.vite-temp/...'` | сборка запущена от `www-data`, а `node_modules`/кеш Vite принадлежат root (скрипт собирает от root) — запускать `npm run build` через `sudo` |
| Вход «не работает» после выкладки | `SESSION_SECURE_COOKIE=true` на http-стенде — должно быть `false` |
| Страница без CSS/JS | нет `ASSET_URL=/` (скрипт ставит) — иначе ассеты привязаны к `APP_URL` |
| `version` в `/health` старее ожидаемого | сборка не прошла (скрипт падает на манифесте) или `optimize` не выполнился |
| Real-time молчит | `supervisorctl status reverb`, `REVERB_ALLOWED_ORIGINS`, WS через nginx `/app/` |
| Очередь стоит | `supervisorctl status horizon`, `artisan horizon:status` |
| `git clean` удалил пустые каталоги каркаса | скрипт восстанавливает `storage/*` и `bootstrap/cache` после clean |
| Две выкладки одновременно | блокировка `/var/lock/larabooru-deploy.lock` (flock) — вторая упадёт сразу |

## 10. Журнал выкладок

| Дата (MSK) | Коммит | Бэкап | Что |
|---|---|---|---|
| 2026-11-29 09:36 | `9bb5b97` | `db-20261129T062955Z.dump` | волны 0–3, миграция индекса жалоб |
| 2026-11-29 22:1x | `68484a2` | — | аккордеон тегов в сайдбаре (перед этим применена миграция индексов сортировки) |
| 2026-12-01 21:56 | `25f2a11` | `db-20261201T185626Z.dump` | **волны 4–7**; `migrate` — «Nothing to migrate», build 94 ассета, `ASSET_URL=/` + `APP_VERSION`, smoke 8/8, `responsive` 4/4 против живого стенда, WS `/app/` — 101 |
| 2026-12-01 22:23 | `5996222` | `db-20261201T192337Z.dump` | скроллбары в тон теме; smoke 8/8, CSS-ассет с `::-webkit-scrollbar` проверен на стенде |
| 2026-12-01 23:39 | `be5fa2e` | `db-20261201T203939Z.dump` | CI-фиксы e2e (ASSET_URL, DMail-спек, realtime-skip) + мобильная шапка 375; smoke 8/8 |
| 2026-12-02 19:57 | `6d8c053` | `db-20261202T165703Z.dump` | **волна 8**: живое «назад», рейтинг в cookie, поповер «все теги», CI-кэш composer. `--dry-run` → боевой запуск, **83 с** (composer — «Nothing to install», build 95 ассетов), smoke 8/8, `/health` = `6d8c053`, Horizon и Reverb `RUNNING`; единственный 503 в nginx — `POST /login` во время maintenance |
| 2026-12-02 20:49 | `ed5f62f` | `db-20261202T174925Z.dump` | **картинный счётчик «изображений в постах»** на главной (режим `counter`): 73 с, smoke 8/8, `/health` = `ed5f62f`, на стенде счётчик показывает **25** («2», «5»), `/images/counter/*.png` — 200, старых текстовых счётчиков в DOM нет, Horizon и Reverb `RUNNING` |
| 2026-12-02 22:21 | `1614f0b` | `db-20261202T192144Z.dump` | **волна 9**: полоса пула и родственных постов (9.1–9.3; e2e — без влияния на контур). 86 с, smoke 8/8, `/health` = `1614f0b`; на `/posts/11` полоса показывает пул «Girls» («1 из 3»), миниатюры и «Открыть пул», высота 94 px, консоль чистая, Horizon/Reverb `RUNNING` |
| 2026-12-02 23:30 | `e709f06` | `db-20261202T203040Z.dump` | **правки волны 9 по замечаниям**: строка возврата полосы на месте полосы, подписи «родитель/дочерний» под миниатюрами. 81 с, smoke 8/8, `/health` = `e709f06`; Horizon в момент smoke был `STARTING` (через ~50 с — `RUNNING`). SSH-сессия деплоя оборвалась на сборке (VPS 2 ГБ), но `setsid` довёл заход до конца — после следующего захода проверить, не повторится ли обрыв |
| 2026-12-03 21:41 | `ebc462f` | `db-20261203T183953Z.dump` | **волна 10**: родитель/дочерние (поле в модалке, гварды, API) и состав пула (добавление по ULID, удаление с подтверждением). ~110 с, smoke 8/8, `/health` = `ebc462f`, Horizon/Reverb `RUNNING`. На стенде проверено `tester@`: поле «Родительский пост» есть, подсказка «ID или ULID поста», добавление по ULID → карточка, кнопка «Убрать из пула» → подтверждение → «Постов: 0»; консоль чистая |
| 2026-12-03 22:55 | `c9a8ed5` | `db-20261203T195213Z.dump` | **чипы родства на мобильном — действия**: «Родительский пост» / «Ещё вариантов» → ссылки на родителя, «Дочерних: N» раскрывает ленту; D-1 в стрелках `‹/›` и чипах пулов (unlisted-сосед больше не 404). ~2.5 мин, smoke 8/8, `/health` = `c9a8ed5`, Horizon/Reverb `RUNNING`. Проверка на стенде: `/posts/11` на 375 px — полоса рендерится (12 интерактивных элементов), консоль чистая; постов с родством на стенде по-прежнему нет |
| 2026-12-04 20:43 | `1d90955` | `db-20261204T174333Z.dump` | **волны 11–12**: дети удалённого родителя отсоединяются (`lockForDeletion`, web + API) и баннер очереди модерации на главной. `--dry-run` → боевой запуск, **190 с**, миграций нет (`migrate` — ничего не применено), smoke 8/8, `/health` = `1d90955`, Horizon/Reverb `RUNNING`; в бандле `Home-xY6kAD9l.js` есть `home-queue-banner` и `queue_banner`; у гостя баннера нет — в данных страницы `"queue":null`; за сутки 0 ошибок в `laravel.log` и 0 ответов 5xx (199×200, 68×400 — боты, 8×101 WebSocket) |
| 2026-12-04 21:51 | `bbd5950` | `db-20261204T185150Z.dump` | **хотфикс зависимостей по CVE**: `composer.lock` — `laravel/framework 13.42.0 → 13.45.0`, `symfony/* 8.1.x → 8.2.0` (закрыто 19 advisories, в т.ч. CVE-2026-142610 HIGH, из-за которого упал Trivy в CI). `--dry-run` → боевой, smoke 8/8, `/health` = `bbd5950`; на стенде `composer show` — `v13.45.0`/`v8.2.0`, `composer audit` — «No security vulnerability advisories found», 0 ошибок за сутки, 0 ответов 5xx, Horizon/Reverb `RUNNING` |
| 2026-12-04 22:30 | `ab300c2` | `db-20261204T193006Z.dump` | **волна 13**: блокировка родителя в `UpdatePostAction`, `TagNotProtected` для алиасов/импликаций, `?download=1` с `Content-Disposition: attachment`. `--dry-run` → боевой, smoke 8/8, `/health` = `ab300c2`, Horizon/Reverb `RUNNING`. Живая проверка: `/media/originals/2026/11/a8fbe1dad4e5283e2c6577ce5ecd70a9.jpg` — без флага inline (`image/jpeg`, без `Content-Disposition`), с `?download=1` — `attachment; filename="a8fbe1dad4e5283e2c6577ce5ecd70a9.jpg"`; в бандле `Show-jYYV2ZYZ.js` есть `download=1`; 0 ошибок за сутки, 0 ответов 5xx |
| 2026-12-04 23:38 | `5218c65` | `db-20261204T203642Z.dump` | **волна 14**: счётчик скачиваний (`posts.downloads_count`, ADR-0025) и `media:prune-orphans` (карантин + TTL). `--dry-run` → боевой, **83 с**, миграция `2026_12_04_230000_add_downloads_count_to_posts_table` — `[11] Ran`, smoke 8/8, `/health` = `5218c65`, Horizon/Reverb `RUNNING`. Живая проверка: `/media/originals/2026/11/a8fbe1dad4e5283e2c6577ce5ecd70a9.jpg?download=1` → 200 + `Content-Disposition: attachment`, `downloads_count` 0 → 1, в HTML страницы поста `"downloads_count":1` |
| 2026-12-04 23:51 | `8ba893a` | `db-20261204T204951Z.dump` | **фикс по итогам живой проверки**: `media:prune-orphans` считал `.gitignore` в каталогах диска сиротой (dry-run на стенде — 159 файлов, включая служебные `.gitignore`) → скрытые файлы пропускаются, тест «hidden service files are kept». **78 с**, smoke 8/8, `/health` = `8ba893a`; после фикса отчёт — **155 файлов (9.2 МБ)**, `.gitignore` целы, счётчик сохранился; в 03:30 первый ночной `--delete` уберёт их в `quarantine/2026-12-05/` (восстановимы 7 дней) |
| 2026-12-05 13:22 | `956fd6f` | `db-20261205T102123Z.dump` | **волна 15**: массовые операции с тегами (`PATCH /tags/bulk`, липкая панель, защита, вид удалённых). `--dry-run` не запускался (скрипт не менялся, миграций нет), боевой — **~84 с**, `migrate` — «Nothing to migrate», smoke 8/8, `/health` = `956fd6f`, Horizon/Reverb `RUNNING`. Живая проверка под временной ролью `tester@` (потом возвращена `user`): `manage_tags`/`manage_history` — true, `?trashed=1` показывает удалённый тег, `PATCH /tags/bulk` (категория) — 302 и категория сменилась у обоих тестовых тегов, история — 2 записи; защищённый тег отклонил пачку (`errors.ids` = «Защищённые теги нельзя менять массово…»); гость — `PATCH` 419, панели нет; временные теги удалены |
| 2026-12-05 13:59 | `fae94a2` | `db-20261205T105750Z.dump` | **волна 16**: сводка дашборда 2.0 — график активности за 14 дней из `analytics_daily_aggregates` и панель очередей (`config/dashboard.php`, `failed_jobs`, `job_tasks`), ссылка `/horizon` только админу. Боевой запуск **~90 с**, smoke 8/8, `/health` = `fae94a2`, Horizon/Reverb `RUNNING`. Живая проверка под временной ролью `tester@`: гость `/dashboard` → 302, модератор → 200 с `activity`/`queues` (6 очередей), `view_horizon:false`; после снятия роли та же сессия → 403. Найдено: посты/комментарии/регистрации за период нулевые при непустых `posts.viewed` (11 и 85) — дашборд показывал «аналитика не собрана» |
| 2026-12-05 14:14 | `30e3a46` | `db-20261205T111305Z.dump` | **фикс по живой проверке**: `posts.viewed` — четвёртая линия графика, текст пустого состояния уточнён. **~89 с**, smoke 8/8, `/health` = `30e3a46`; после выкладки серия 14 дней с `views` 0…85, `queues` — 6 имён, роль `tester@` возвращена `user` |
| 2026-12-05 15:39 | `ca07ca3` | `db-20261205T123750Z.dump` | **волна 17**: аватар — Imagick-кроп 256×256 WebP, поворот по EXIF, strip, лимит стороны исходника, общий MD5-файл не удаляется. Боевой **~85 с**, smoke 8/8, `/health` = `ca07ca3`, Horizon/Reverb `RUNNING`. Живая проверка `tester@`: PNG 400×200 → `avatars/192c4f537a2280f1520b17bcd2b0165f.webp`, файл 256×256 WEBP без профилей, `/media/…` → 200 `image/webp`; затем аватар удалён, `avatar_path` = NULL |
| 2026-12-05 16:01 | `f6de503` | `db-20261205T125952Z.dump` | **волна 18**: тесты на стенде — отдельное дерево `/var/www/larabooru-test` со своим dev-vendor, чанковый раннер `scripts/test-stand.sh`, `phpunit.xml` фиксирует `APP_URL`/`REVERB_ALLOWED_ORIGINS`. **~92 с**, smoke 8/8, `/health` = `f6de503`. Первый полный прогон: 47 чанков, 1 fail — `Security` (ожидал `ws://localhost:8000`, на стенде `APP_URL=lb.antipin.net`) |
| 2026-12-05 16:14 | `bf8f72b` | `db-20261205T131320Z.dump` | **фикс по Pro-ревью**: в план раннера добавлены `tests/Feature/*.php` (11 файлов, включая `TestingEnvironmentTest` — страж тестовой БД), guard для `TEST_ROOT`, тестовый `.env` → `APP_ENV=testing`/`DB_DATABASE=larabooru_develop_test`, §8 runbook. **~76 с**, smoke 8/8, `/health` = `bf8f72b`. Полный прогон на стенде — **58 чанков, 0 проблем, 483 с** |
| 2026-12-05 16:43 | `4d12dbf` | `db-20261205T134102Z.dump` | **волна 19**: a11y-прогон — контраст подвала и «Предыдущий/Следующий», label-in-name карточек постов, фокус после ошибки формы, `scripts/a11y-live-check.mjs`. smoke 8/8, `/health` = `4d12dbf`; первый прогон 10/11 (повторная ошибка не фокусировала) |
| 2026-12-05 16:47 | `7604777` | `db-20261205T134619Z.dump` | фокус после ошибки через компонент `FocusFirstError` (`page.props.errors`): `router.on('error')` не срабатывает на redirect back из Fortify (302, не 4xx). smoke 8/8, `/health` = `7604777` |
| 2026-12-05 16:51 | `a46c6b6` | `db-20261205T135035Z.dump` | `DialogTrigger asChild` в тегах (axe nested-interactive ×60) и `aria-label` у фильтра статуса задач; стафф-страницы — 0 нарушений. smoke 8/8, `/health` = `a46c6b6` |
| 2026-12-05 17:08 | `07ff194` | `db-20261205T140707Z.dump` | **финал волны 19** по Pro-ревью: повторная ошибка снова фокусирует (дедуп по объекту `errors`), `id` ошибок на auth-формах → работает `aria-describedby`, ♥ скрыт от скринридера, скрипт требует `A11Y_BASE_URL` и ассертит `aria-invalid`/`aria-describedby`/повтор. smoke 8/8, `/health` = `07ff194`; a11y — **11/11 PASS**, axe 9 страниц — 0 |
| 2026-12-05 18:28 | `376745f` | `db-20261205T152612Z.dump` | **волна 20**: мастер удаления родителя — `DeletePostDialog` (семья: оставить/reparent; пулы: оставить/очистить/удалить), `DeletePostRequest/Action`, `reparentChildren`; Pro-фиксы (`post_count` при keep, fail-closed типы). ~110 с, smoke 8/8, `/health` = `376745f`; живая проверка: reparent + очистка пула + удаление пула, БД сошлась, демо-данные убраны, роль `tester` возвращена |
| 2026-12-05 19:10 | `dec9c89` | `db-20261205T160818Z.dump` | **волна 21**: родительский пост первым в пуле — `Pool::posts()` (подзапрос по неудалённым детям + `sequence`), `PoolMembershipService::add()` (родитель → sequence 1 со сдвигом), веб/API через один сервис, полоса наследует порядок. ~110 с, smoke 8/8, `/health` = `dec9c89`; живая проверка «Girls»: карточки `11 → 10 → 9`, на странице родителя «1 из 3» |
| 2026-12-05 19:44 | `2ef894d` | `db-20261205T164158Z.dump` | **волна 22**: глубина детей ≤ 1 — `UpdatePostRequest` + `UpdatePostAction` (под блокировкой): у поста с детьми родителя нет, родитель — только корень; снятие родителя разрешено; тексты/подсказка ru/en. ~110 с, smoke 8/8, `/health` = `2ef894d`; живая проверка: модалка правки даёт 422 «Глубина детей…» и «У поста есть дочерние…», `parent_id` не изменились, демо-данные убраны |
| 2026-12-05 20:25 | `f96391c` | `db-20261205T172357Z.dump` | **волна 23**: удаление из пула — `RemoveFromPoolDialog` (только пост / с дочерними / новый родитель), `RemovePostFromPoolRequest` + `PoolMembershipService::remove` (reparent глобально только стафф, `with_children` только в пуле), `children_in_pool`/`can.reparent` в контракте. ~110 с, smoke 8/8, `/health` = `f96391c`; живая проверка: reparent (старый родитель на сайте без детей, `second → first`) и «с дочерними» (пул пуст, посты на сайте), демо-данные убраны, роль `tester` возвращена |
| 2026-12-05 21:08 | `71f2585` | `db-20261205T180553Z.dump` | **волна 24**: «Передать детей» на странице родителя — `POST /posts/{post}/transfer-children`, `PostPolicy::transferChildren` (staff), `TransferPostChildrenAction`, кнопка+диалог, `can.transfer_children` в контракте; Pro-фикс TOCTOU в `reparentChildren` (блокировки до чтения). ~150 с, smoke 8/8, `/health` = `71f2585`; живая проверка: дети переданы (`second → first`), старый родитель на сайте и в пуле, кнопка исчезла, демо-данные убраны, роль `tester` возвращена |
| 2026-12-05 21:50 | `4a2e089` | `db-20261205T184732Z.dump` | **волна 25**: API-паритет — `DELETE /api/v1/pools/{pool}/posts/{post}` с `with_children`/`new_parent_ulid`, `POST /api/v1/posts/{post}/transfer-children`; бейджи в сетке пула (`is_variant`, `parent_ulid`, `parent_in_pool`; «вариант» / «родитель вне пула», скрытый родитель не раскрывается). Pro-фикс: родитель грузится целиком (partial-select ломал политику). ~110 с, smoke 8/8, `/health` = `4a2e089`; живая проверка: «вариант · родитель вне пула» (видимый родитель вне пула), «вариант» (скрытый родитель), у «Girls» бейдж у варианта, демо-данные убраны |
| 2026-12-06 12:35 | `ebcf378` | `db-20261206T093406Z.dump` | **волна 28**: кастомные страницы ошибок — Blade `401/403/404/419/429/500/503`, общий `errors.page`, статический `/css/errors.css` и прозрачные маскоты `/images/errors/*.png`; тексты ru/en, без Vite/Inertia/inline-JS, `noindex`. Pest `ErrorPagesTest` (8). ~115 с, smoke 8/8, `/health` = `ebcf378`; живая проверка: `/this-route-does-not-exist` → 404, маскот `/images/errors/404.png`, CSS и бабл на месте (desktop/mobile) |
| 2026-12-06 12:47 | `aa16f9d` | `db-20261206T094625Z.dump` | **волна 28, адаптив бабла**: при ширине ≤1300px бабл прижат к правому краю, больше не обрезается в Inertia-модалке 429/419. ~110 с, smoke 8/8, `/health` = `aa16f9d`; живая проверка: 419 по `POST /logout` без CSRF, 429 после 5 неверных входов |
| 2026-12-06 13:11 | `33e97d8` | `db-20261206T100859Z.dump` | **волна 28, 403/логин**: для авторизованного 403 кнопки «На главную»/«Профиль» вместо «Войти»; `RedirectIfAuthenticated` ведёт на `/`, а не на staff-only `/dashboard`. ~110 с, smoke 8/8, `/health` = `33e97d8`; живая проверка: tester → `/admin/settings` → «На главную»/«Профиль», клик ведёт на `/`; `/login` под авторизацией → `/` |
| 2026-12-06 13:30 | `a2bc429` | `db-20261206T102848Z.dump` | **волна 29**: существующий недоступный пост по ULID (18+/private/pending/flagged) → 403; числовой id по-прежнему только public+active (D-1), иначе 404; API без изменений (404). Pest 997. ~110 с, smoke 8/8, `/health` = `a2bc429`; живая проверка: гость `/posts/15` → 403 с маскотом, неизвестный `/posts/999999` → 404, tester `/posts/15` → 200 |
| 2026-12-12 07:27 | `405f65e` | `db-20261212T042647Z.dump` | **волна 30**: отсчёт `Retry-After` на 429/503 (блок «N секунд», полоса и `meta refresh` — только до 300 с, дальше честное число без автообновления), фолбэки `errors::4xx`/`errors::5xx` для кодов без шаблона, бабл и стикер внутри `.character`, декор вынесен в слой `.bg`; `deploy-stand.sh` → `down --retry=60 --refresh=60`. `--dry-run` → боевой, **~110 с**, `migrate` — «Nothing to migrate», smoke 8/8, `/health` = `405f65e`, Horizon/Reverb `RUNNING`. Живые проверки: 404 с новым баблом и без блока отсчёта, `POST /` → 405-фолбэк с маскотом 404, 6-я попытка `POST /login` → 429 (`Retry-After: 25`), `down --retry=30 --refresh=30` → 503 с `Retry-After: 30`/`Refresh: 30` и отсчётом, после `up` — 200 |
| 2026-12-12 21:51 | `3ad3351` | `db-20261212T184829Z.dump` | **волна 31, шаг 1 ревью бэкенда (A1+A2)**: единая `CreatePostAction` для веба и API (withTrashed-дедуп, catch unique-md5, `unlisted→public`, видео по `MediaSettings::videoFormats()`); идемпотентная обработка (`preservingOriginal()`, temp до конца, guard, `failed()` → `failed` + `md5=null`); миграция `2026_12_12_000000` (`md5` nullable, CHECK + `failed`); `keepOriginal*` только при publish. `--dry-run` → боевой, миграция `[136 ms] Ran`, smoke 8/8, `/health` = `3ad3351`, Horizon/Reverb `RUNNING`. Живая проверка API (токен `tester@` через tinker, затем удалён): PNG → **201**, через ~10 с `GET /api/v1/posts/{ulid}` → **200** `status=active`, `visibility=public` (restore после `unlisted`); мягкое удаление поста → повторная загрузка того же файла → **422** `errors.file` «дубликат по MD5» (в старом API был бы 500); тестовые пост/токен/файлы убраны, осиротевший JPG удалён |
| 2026-12-12 22:58 | `0e5bacb` | `db-20261212T194739Z.dump` | **волна 31, шаг 2 ревью бэкенда (A3+B1)**: `PostObserver::updated()` пересчитывает `tags.post_count`/`safe_post_count` только при смене `tags_array`/`status`/`rating` (delete/restore — через `deleted`/`restored`); `CountersService` — ранний выход на `[]`, дедуп/сортировка ID; `PostTagArrays::sync` → `saveQuietly()`; единственная точка recompute/`invalidateCache`/`PostTagsUpdated` — `UpdatePostTagsAction` (`executeQuietly()` для массовых); alias/implication/rewrite/mass-edit — один пересчёт и одна инвалидация related-кэша на пачку, сброс `post:*` по чанкам. Миграций нет. `--dry-run` → боевой, `migrate` — «Nothing to migrate», smoke 8/8, `/health` = `0e5bacb`, Horizon/Reverb `RUNNING`. Живая проверка API (токен `tester@`, затем удалён): PNG с тегом → **201**, после обработки счётчики тега **1/1** (`active`+`safe`); `PATCH rating=questionable` → **1/0** (`post_count` не изменился, `safe_post_count` −1); после «порчи» счётчиков до `999/999` `PATCH source=<url>` → **999/999** (незначимое поле не пересчитывает — гейт работает); `PATCH rating=safe` → **1/1**; soft delete поста → **0/0**; тестовые пост/тег/токен/файлы убраны |
| 2026-12-13 09:35 | `60c0614` | `db-20261213T063505Z.dump` | **волна 31, шаг 3 ревью бэкенда (B2)**: `config/queue.php` — `after_commit => true` для database/redis/beanstalkd/sqs; новый `App\Support\Database\AfterCommit` (внутри транзакции — `DB::afterCommit`, в тестах сразу); `PostObserver` (updated/deleted/forceDeleted/restored), `UpdatePostTagsAction::execute` и `InvalidateRelatedTagsCache` сбрасывают `post:*`/related-кэш и ставят `RecomputeRelatedTagsJob` после коммита. Миграций нет. `--dry-run` → боевой, `migrate` — «Nothing to migrate», smoke 8/8, `/health` = `60c0614`, Horizon/Reverb `RUNNING`. Живая проверка B2 (скрипт от `www-data`): `QUEUE_CONNECTION=redis`, `after_commit=true` у database и redis; `RewriteTagArraysJob` на необслуживаемую очередь `step3-check` внутри `DB::transaction` — размер очереди **до=0, внутри=0, после коммита=1** (push отложен), очередь очищена (`Cleared 1 job`) |
| 2026-12-13 10:44 | `4759e45` | `db-20261213T074434Z.dump` | **волна 31, шаг 4 ревью бэкенда (B3+B4) + CI-гигиена (Pint)**: синхронный `tags_array` при переименовании, сверка `tags:reconcile-arrays` (расписание 04:15), алиасы в поиске, импликации в alias-job, атомарные одобрения; миграция `2026_12_13_000000_add_name_index_to_tag_aliases` — `[50.60 ms] DONE`, индекс `tag_aliases_name_pending_index` на месте. `--dry-run` → боевой, smoke 8/8, `/health` = `4759e45`, Horizon/Reverb `RUNNING`. Живьём: `tags:reconcile-arrays --limit=200` — «Расхождений нет» (exit 0; после проверок повторно чисто); `PostTagArrays::syncForTag('1girl')` — 18 строк, `tags_array` поста не изменился; временный тег `zz-e2e-alias-src` + одобренный алиас на `1girl` — поиск по алиасу = 18 (как по цели), тестовые тег/алиас удалены. Коммиты `195c7e6`/`7b6147c` (oxfmt `errors.css`, лимит входа E2E) — в следующем заходе |
| 2026-12-13 12:36 | `d3599e6` | `db-20261213T092303Z.dump` | **волна 32, шаг 5 ревью бэкенда (B5+B6)**: API-поиск по тем же правилам, что веб (И, `-тег`), видимость через политику (скрытый → 403), удаление через `DeletePostAction`; `API_PUBLIC_READ` уже закрывал всё чтение. **Первый прогон скрипта упал на `npm run build`** — сетевой `ConnectTimeoutError` на 138.199.24.219:443, `public/build` к этому моменту удалён → `/login` 500 (трап снял maintenance). Восстановление вручную от root: `npm run build` (48.9 с), `migrate` — «Nothing to migrate», `APP_VERSION=d3599e6`, `optimize:clear`/`optimize`, `chown`, `horizon:terminate`, `reverb restart`, `php-fpm reload`, `up`. Smoke 8/8, `/health` = `d3599e6`, Horizon/Reverb `RUNNING`. Живьём: `?tags=1girl+highres` — **9** (И), `?tags=1girl+-highres` — **6** (исключение), `?rating=nope` → **422**, explicit-пост гостем → **403**, неизвестный ULID → **404**. Грабли — §9 |
| 2026-12-13 13:56 | `bb3f52d` | `db-20261213T105450Z.dump` | **волна 33, шаг 6 ревью (6.1/6.2/6.6) поверх шага 5**: гонки тегов/избранного, соединения `long`/`images`/`analytics` с лимитами и уникальностью джоб, кодировки. `--skip-npm-ci`, build OK, `migrate` — «Nothing to migrate», smoke 8/8, `/health` = `bb3f52d`, Horizon/Reverb `RUNNING` (новый `supervisor-tags`). **После выкладки `.env` обновлён** под новую топологию: `REDIS_QUEUE_RETRY_AFTER=150`, `DB_QUEUE_RETRY_AFTER=90`, `LONG=1860`, `IMAGES=660`, `ANALYTICS=360`, затем `optimize` и `horizon:terminate`. Живьём: `config` — redis 150, images 660, analytics 360, long 1860, video/tags-супервизоры на `long`; API-аплоад PNG 64×64 → **201**, через 10 с `status=active`, `visibility=public`, preview сгенерирован (images-очередь работает); тестовый пост/токен/файлы убраны (`posts_left=0`, `token_left=0`) |
| 2026-12-13 17:13 | `7ec0e06` | `db-20261213T141353Z.dump` | **волны 34–35, шаг 6.3+6.4**: тип файла по содержимому (G7), lazy-guard в тестах (G1), переводы `Inertia::once` (G2), Redis-буфер аналитики с пачечным flush (G3). `--skip-npm-ci`, build OK, `migrate` — «Nothing to migrate», smoke 8/8, `/health` = `7ec0e06`, Horizon/Reverb `RUNNING`. Живьём: `/` — 200, словарь переводов в initial page JSON; `AnalyticsBuffer::push` → `true`; через минуту cron (`/etc/cron.d/larabooru`: `schedule:run` каждую минуту) `FlushAnalyticsBufferJob` записал событие в `analytics_events`, тестовая запись удалена |
| 2026-12-13 18:26 | `ee44d38` | `db-20261213T152602Z.dump` | **волна 36, шаг 6.5 (G6)**: `PostController` 405 → 175 строк, логика в `PostListFilters`/`PostFeedService`/`PostIndexPageService`/`PostPageService`/`PostResolver`/`PostPermissions`/`RelatedPostsService`; главная — через `PostIndexPageService`; ADR-0027. Попутно: флак `TestDataSeederTest` устранён (первый пост всегда с комментарием/избранным). `--skip-npm-ci`, smoke 8/8, `/health` = `ee44d38`, Horizon/Reverb `RUNNING`. Живьём: `/`, `/posts?tags=1girl&sort=score&rating=safe`, `/posts/11`, `/api/v1/posts?tags=...` — 200; в JSON есть `filters`/`sidebarTags` на ленте и `kinship`/`can` на посте |
| 2026-12-13 21:31 | `1f64bde` | `db-20261213T183111Z.dump` | **волна 37**: Sentry-обвязка (1.4), follow-up'ы тегов/событий (3.1–3.3), доки (3.6). `--skip-npm-ci`, smoke 8/8, `/health` = `1f64bde`, Horizon/Reverb `RUNNING`. **Деплой шёл старым `/root/deploy-stand.sh`** (без `SENTRY_RELEASE`) — скрипт обновлён из origin, `SENTRY_RELEASE=1f64bde` прописан в `.env` + `optimize`. Живьём: смена категории — порядок `tags_array` канонический; откат переименования — массив вернулся; soft-deleted цель алиаса — 422, `pending`; `tags:reconcile-arrays` — «Расхождений нет»; `sentry:test` — «Could not discover DSN» (DSN ждёт владельца). **На будущее:** перед выкладкой обновлять `/root/deploy-stand.sh` из origin (runbook §4), иначе новые шаги скрипта не применяются |

> Скрипт проверен на моке (полный прогон с заглушками команд в WSL) и **боевыми запусками
> 2026-12-01** (заход `68484a2 → 25f2a11`) и **2026-12-02** (`be5fa2e → 6d8c053`, 83 с;
> `6d8c053 → ed5f62f`, 73 с — картинный счётчик). Перед следующим заходом — `--dry-run`,
> затем без флагов.

## 11. Тесты на стенде

Стенд — 1 vCPU / 2 ГБ RAM, прод-зависимости без Pest. Полный прогон одной
командой на стенде невозможен: команды `artisan test` нет (dev-пакеты не
установлены), а прогон «всё сразу» упирается в память — OOM-killer убивает php
(~1.6 ГБ RSS). Поэтому тесты идут из **отдельного дерева** со своим vendor,
последовательно, чанками.

### 11.1. Подготовка (нужен root)

```bash
cd /var/www/larabooru
sudo git fetch origin main
sudo bash larabooru.develop/scripts/stand-test-setup.sh
```

Скрипт клонирует `/var/www/larabooru-test` (или синхронизирует с `origin/main`),
копирует `.env` (chmod 600) и `public/build` (без манифеста `@vite` роняет
страницы), создаёт storage и ставит dev-зависимости `composer install`.
Прод-дерево и прод-vendor не меняются. Повторять после каждой выкладки —
скрипт идемпотентен.

### 11.2. Прогон

```bash
cd /var/www/larabooru-test/larabooru.develop

# весь набор: Unit + каждый каталог Feature отдельным процессом; Media — пофайлово
sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh

# одна группа / один файл
sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh --group=Security
sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh --file=tests/Feature/Users/AvatarTest.php

# что будет запущено
sudo -u www-data env HOME=/tmp bash scripts/test-stand.sh --list
```

Настройки: `TEST_MEMORY_LIMIT` (512M), `TEST_CHUNK_TIMEOUT` (1200 с),
`TEST_HEAVY_GROUPS` (`Media` — пофайлово). Лог — `storage/logs/test-stand-<ts>.log`,
итог — «N OK, M с проблемами»; при ошибках код 1 и список проблемных чанков.

### 11.3. Что важно знать

- БД — `larabooru_develop_test` (задана в `phpunit.xml`); прод-база `larabooru`
  не затрагивается.
- `phpunit.xml` фиксирует `APP_URL=http://localhost:8000` и
  `REVERB_ALLOWED_ORIGINS=localhost`: иначе тесты CSP/Realtime/Origin зависят от
  домена стенда (на стенде `APP_URL=http://lb.antipin.net`).
- Чанк — отдельный процесс: OOM одного каталога не валит остальные; `--parallel`
  на 1 vCPU/2 ГБ не используется.
- Полный прогон на стенде — около **8 минут** (2026-12-05: **58 чанков, 0 проблем,
  483 с**, включая `TestingEnvironmentTest`).
- Параллельно с прогоном не выкладывать стенд: тесты используют тестовую БД, но
  нагрузка на 1 vCPU заметна.

## 12. Sentry и мониторинг стенда (план волны 37 §1.4)

- DSN и `SENTRY_RELEASE` — в `.env` стенда; release совпадает с `/health`
  (deploy-скрипт пишет `SENTRY_RELEASE=<sha>`).
- Проверка после выкладки: `php artisan sentry:test`, затем событие в Sentry с тем же release.
- Frontend — `VITE_SENTRY_DSN`/`VITE_SENTRY_RELEASE` в `.env` **до** `npm run build`
  (Vite подставляет значения на сборке); без DSN блок не грузится.
- Алерты/uptime — общий чек-лист в `docs/deploy.md` §«Sentry и мониторинг».
