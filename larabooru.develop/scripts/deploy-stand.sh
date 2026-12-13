#!/usr/bin/env bash
#
# deploy-stand.sh — выкладка origin/main на стенд lb.antipin.net (VPS без Docker).
#
# Стенд: Ubuntu 26.04, PHP-FPM 8.5, PostgreSQL 16, Redis 8, nginx,
# Horizon + Reverb под supervisor, cron schedule:run.
# Код: /var/www/larabooru, пользователь www-data.
#
# Порядок (см. docs/deploy-stand.md):
#   бэкап БД/.env/sha → maintenance → git reset --hard origin/main →
#   composer install --no-dev → npm ci + build → migrate --force →
#   .env (ASSET_URL, APP_VERSION) → optimize → права → рестарты → up → smoke.
#
# Использование:
#   bash scripts/deploy-stand.sh --dry-run      # показать шаги, ничего не менять
#   bash scripts/deploy-stand.sh                # выкладка origin/main
#   bash scripts/deploy-stand.sh --ref <sha>    # выложить конкретный коммит (откат)
#   bash scripts/deploy-stand.sh --skip-backup  # без pg_dump (НЕ для боевого захода)
#
# Скрипт можно запускать прямо из клона: он копирует себя в /root и
# перезапускается оттуда, чтобы `git reset --hard` не оборвал выполнение.
#
set -Eeuo pipefail

# ---------------------------------------------------------------- конфигурация
APP_DIR="${APP_DIR:-/var/www/larabooru/larabooru.develop}"
BRANCH="${BRANCH:-main}"
APP_USER="${APP_USER:-www-data}"
PHP_BIN="${PHP_BIN:-php}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.5-fpm}"
SUPERVISORCTL="${SUPERVISORCTL:-supervisorctl}"
REVERB_PROGRAM="${REVERB_PROGRAM:-reverb}"
HORIZON_PROGRAM="${HORIZON_PROGRAM:-horizon}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/larabooru}"
KEEP_BACKUPS="${KEEP_BACKUPS:-10}"
DEPLOY_KEY="${DEPLOY_KEY:-/root/.ssh/larabooru_deploy}"
BASE_URL="${BASE_URL:-http://lb.antipin.net}"
NODE_HEAP_MB="${NODE_HEAP_MB:-1536}"
MIN_FREE_MB="${MIN_FREE_MB:-2048}"
LOCK_FILE="${LOCK_FILE:-/var/lock/larabooru-deploy.lock}"
TARGET_REF="${TARGET_REF:-origin/${BRANCH}}"

DRY_RUN=0
SKIP_BACKUP=0
SKIP_NPM_CI=0

TS="$(date -u +%Y%m%dT%H%M%SZ)"
LOG_FILE=""
PREV_SHA=""
NEW_SHA=""
DUMP_FILE=""
ENV_BACKUP=""

# ------------------------------------------------------------------- утилиты
log() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
info() { printf '    %s\n' "$*"; }
warn() { printf '\033[1;33m[warn] %s\033[0m\n' "$*" >&2; }
err() { printf '\033[1;31m[error] %s\033[0m\n' "$*" >&2; }
die() {
    err "$*"
    exit 1
}

# run <cmd...> — выполняет команду (в dry-run только печатает).
run() {
    if ((DRY_RUN)); then
        printf '    [dry-run] %s\n' "$*"

        return 0
    fi

    info "$*"
    "$@"
}

artisan() {
    (cd "$APP_DIR" && run "$PHP_BIN" artisan "$@")
}

env_get() {
    # Значение из .env по ключу (последнее вхождение, без кавычек).
    local key="$1"

    grep -E "^${key}=" "$APP_DIR/.env" 2>/dev/null |
        tail -n 1 |
        cut -d= -f2- |
        sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

env_set() {
    # Идемпотентно проставляет KEY=VALUE в .env (добавляет в конец, если нет).
    local key="$1"
    local value="$2"

    if grep -qE "^${key}=" "$APP_DIR/.env"; then
        if [[ "$(env_get "$key")" == "$value" ]]; then
            info ".env: ${key} уже ${value}"

            return 0
        fi

        run sed -i "s|^${key}=.*|${key}=${value}|" "$APP_DIR/.env"
    else
        if ((DRY_RUN)); then
            info "[dry-run] .env: добавить ${key}=${value}"

            return 0
        fi

        printf '\n%s=%s\n' "$key" "$value" >>"$APP_DIR/.env"
        info ".env: добавлен ${key}=${value}"
    fi
}

on_error() {
    local line="$1"
    local code="$2"

    err "Сбой на строке ${line} (код ${code})"

    if [[ -n "$PREV_SHA" ]]; then
        warn "Откат: инструкция — docs/deploy-stand.md §6, кратко:"
        warn "  cd ${APP_DIR} && git reset --hard ${PREV_SHA}"
        warn "  ${PHP_BIN} artisan migrate:rollback --step=<N>  (только если миграции несовместимы)"
    fi

    if [[ -n "$DUMP_FILE" && -f "$DUMP_FILE" ]]; then
        warn "Бэкап БД до захода: ${DUMP_FILE}"
        warn "Восстановление: pg_restore --clean --if-exists -d <db> '${DUMP_FILE}'"
    fi

    if ((!DRY_RUN)) && [[ -f "$APP_DIR/artisan" ]]; then
        warn "Снимаю maintenance-режим, чтобы стенд не отдавал 503."
        (cd "$APP_DIR" && "$PHP_BIN" artisan up >/dev/null 2>&1) || true
    fi

    exit "$code"
}

trap 'on_error $LINENO $?' ERR

usage() {
    sed -n '2,30p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
    exit 0
}

# --------------------------------------------------------------- самокопия
# Скрипт лежит в репозитории, а `git reset --hard` меняет файлы на диске.
# Если запущены из клона — копируем себя в /root и перезапускаемся оттуда,
# иначе bash дочитает уже изменённый файл и упадёт на середине.
script_real="$(readlink -f "${BASH_SOURCE[0]}" 2>/dev/null || printf '%s' "${BASH_SOURCE[0]}")"

if [[ "$script_real" == "$APP_DIR/"* && "${DEPLOY_SELF_COPIED:-0}" != "1" ]]; then
    self_copy="/root/.deploy-stand-${TS}.sh"
    cp "$script_real" "$self_copy"
    chmod 700 "$self_copy"

    DEPLOY_SELF_COPIED=1 exec bash "$self_copy" "$@"
fi

# ------------------------------------------------------------------- разбор
while (($# > 0)); do
    case "$1" in
        --dry-run) DRY_RUN=1 ;;
        --skip-backup) SKIP_BACKUP=1 ;;
        --skip-npm-ci) SKIP_NPM_CI=1 ;;
        --ref)
            (($# >= 2)) || die "--ref требует значение (коммит или ветка)"
            TARGET_REF="$2"
            shift
            ;;
        -h | --help) usage ;;
        *) die "Неизвестный аргумент: $1 (--help)" ;;
    esac

    shift
done

# Стенд держит git-репозиторий в /var/www/larabooru, а Laravel — во вложенном
# larabooru.develop. Если APP_DIR указал на корень репозитория — спускаемся внутрь.
if [[ ! -f "$APP_DIR/artisan" && -f "$APP_DIR/larabooru.develop/artisan" ]]; then
    APP_DIR="${APP_DIR}/larabooru.develop"
fi

# ------------------------------------------------------------------ шапка
if ((!DRY_RUN)); then
    mkdir -p "$BACKUP_DIR" /var/lock
    LOG_FILE="${BACKUP_DIR}/deploy-${TS}.log"

    exec > >(tee -a "$LOG_FILE") 2>&1
fi

log "Выкладка стенда ${BASE_URL} — $(date -u '+%Y-%m-%dT%H:%M:%SZ')"
info "Каталог:      ${APP_DIR}"
info "Целевой ref:  ${TARGET_REF}"
info "Бэкапы:       ${BACKUP_DIR} (храним ${KEEP_BACKUPS})"
((DRY_RUN)) && warn "Режим dry-run: команды только печатаются."
((DRY_RUN)) || info "Лог:          ${LOG_FILE}"

# --------------------------------------------------------------- preflight
log "1/10 Проверки перед выкладкой"

if ((DRY_RUN)); then
    warn "dry-run: пропускаю проверку root."
elif [[ "${EUID}" -ne 0 ]]; then
    die "Нужен root: sudo bash scripts/deploy-stand.sh"
fi

# Репозиторий может быть выше APP_DIR (на стенде git — /var/www/larabooru,
# Laravel — во вложенном larabooru.develop): спрашиваем корень у git.
REPO_DIR="$(git -C "$APP_DIR" rev-parse --show-toplevel 2>/dev/null || true)"

[[ -n "$REPO_DIR" ]] || die "Нет git-репозитория для ${APP_DIR}"
[[ -f "$APP_DIR/artisan" ]] || die "Нет ${APP_DIR}/artisan"
[[ -f "$APP_DIR/.env" ]] || die "Нет ${APP_DIR}/.env"
[[ -f "$APP_DIR/package-lock.json" ]] || die "Нет package-lock.json — npm ci не выполнить"

for bin in git "$PHP_BIN" composer npm curl pg_dump pg_restore; do
    command -v "$bin" >/dev/null 2>&1 || die "Не найдена команда: ${bin}"
done

free_mb="$(df -Pm "$APP_DIR" | awk 'NR==2 {print $4}')"
info "Свободно на диске: ${free_mb} МБ (нужно ≥ ${MIN_FREE_MB})"
((free_mb >= MIN_FREE_MB)) || die "Мало места на диске: ${free_mb} МБ"

app_env="$(env_get APP_ENV)"
info "APP_ENV: ${app_env}"
[[ "$app_env" == "production" ]] || warn "APP_ENV=${app_env}: стенд обычно production"

if ((!DRY_RUN)); then
    exec 9>"$LOCK_FILE"
    flock -n 9 || die "Уже идёт другая выкладка (${LOCK_FILE})"
fi

if command -v git >/dev/null && [[ -f "$DEPLOY_KEY" ]]; then
    export GIT_SSH_COMMAND="ssh -i ${DEPLOY_KEY} -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
fi

PREV_SHA="$(git -C "$APP_DIR" rev-parse HEAD)"
info "Текущий коммит: ${PREV_SHA}"

info "Проверяю доступность origin/"
if [[ "$TARGET_REF" == origin/* ]]; then
    run git -C "$APP_DIR" ls-remote --heads origin "${TARGET_REF#origin/}" >/dev/null
else
    info "Целевой ref не из origin — доступность origin не проверяю."
fi

# Если в рабочем дереве есть локальные правки кода — reset их сотрёт.
dirty="$(git -C "$APP_DIR" status --porcelain --untracked-files=no | grep -v -E '(^|/)\.env$' || true)"
if [[ -n "$dirty" ]]; then
    warn "В рабочем дереве есть отслеживаемые изменения — они будут стёрты:"
    printf '%s\n' "$dirty" | sed 's/^/      /'
fi

# ------------------------------------------------------------- backup
log "2/10 Бэкап: БД, .env, текущий коммит"

ENV_BACKUP="${BACKUP_DIR}/env-${TS}"
DUMP_FILE="${BACKUP_DIR}/db-${TS}.dump"

if ((SKIP_BACKUP)); then
    warn "--skip-backup: бэкап БД пропущен (допустимо только для проверки/стенда без данных)."
elif ((DRY_RUN)); then
    info "[dry-run] pg_dump → ${DUMP_FILE}"
    info "[dry-run] cp .env → ${ENV_BACKUP}"
else
    db_host="$(env_get DB_HOST)"
    db_port="$(env_get DB_PORT)"
    db_name="$(env_get DB_DATABASE)"
    db_user="$(env_get DB_USERNAME)"
    db_pass="$(env_get DB_PASSWORD)"

    [[ -n "$db_name" && -n "$db_user" ]] || die "В .env нет DB_DATABASE/DB_USERNAME"

    info "pg_dump → ${DUMP_FILE}"
    PGPASSWORD="$db_pass" pg_dump -Fc \
        -h "${db_host:-127.0.0.1}" \
        -p "${db_port:-5432}" \
        -U "$db_user" \
        -d "$db_name" \
        -f "$DUMP_FILE"

    [[ -s "$DUMP_FILE" ]] || die "Бэкап БД пустой: ${DUMP_FILE}"
    pg_restore --list "$DUMP_FILE" >/dev/null || die "Бэкап БД не читается pg_restore"
    info "Бэкап БД: $(du -h "$DUMP_FILE" | cut -f1)"

    cp -p "$APP_DIR/.env" "$ENV_BACKUP"
    chmod 600 "$ENV_BACKUP"
    info "Бэкап .env: ${ENV_BACKUP}"
fi

if ((!DRY_RUN)); then
    printf '%s\n' "$PREV_SHA" >"${BACKUP_DIR}/prev-sha-${TS}"
    artisan migrate:status >"${BACKUP_DIR}/migrate-status-${TS}.log" 2>&1 || true
    info "Статус миграций до захода: ${BACKUP_DIR}/migrate-status-${TS}.log"

    # Чистим старые бэкапы, оставляя KEEP_BACKUPS свежих.
    find "$BACKUP_DIR" -maxdepth 1 -name 'db-*.dump' -printf '%T@ %p\n' |
        sort -rn | tail -n +"$((KEEP_BACKUPS + 1))" | cut -d' ' -f2- | xargs -r rm -f
    find "$BACKUP_DIR" -maxdepth 1 -name 'env-*' -printf '%T@ %p\n' |
        sort -rn | tail -n +"$((KEEP_BACKUPS + 1))" | cut -d' ' -f2- | xargs -r rm -f
    find "$BACKUP_DIR" -maxdepth 1 -name 'prev-sha-*' -printf '%T@ %p\n' |
        sort -rn | tail -n +"$((KEEP_BACKUPS + 1))" | cut -d' ' -f2- | xargs -r rm -f
fi

# -------------------------------------------------------- maintenance down
log "3/10 Maintenance mode + подтягиваю ${TARGET_REF}"

# --refresh даёт заголовок Refresh, а страница 503 показывает отсчёт и обновляется сама
# (Retry-After читается в resources/views/errors/page.blade.php).
artisan down --retry=60 --refresh=60 || warn "artisan down не сработал — продолжаю, но стенд будет отдавать ошибки"

# fetch выполняем и в dry-run: иначе целевой коммит считается по устаревшему origin/main.
info "git -C ${APP_DIR} fetch --prune origin"
if ((DRY_RUN)); then
    git -C "$APP_DIR" fetch --prune origin
else
    run git -C "$APP_DIR" fetch --prune origin
fi
NEW_SHA="$(git -C "$APP_DIR" rev-parse "${TARGET_REF}^{commit}")"
info "Целевой коммит: ${NEW_SHA}"

if [[ "$NEW_SHA" == "$PREV_SHA" ]]; then
    warn "${TARGET_REF} не изменился — выкладка повторит текущий код."
fi

run git -C "$APP_DIR" reset --hard "$NEW_SHA"
run git -C "$APP_DIR" clean -fd -- app bootstrap config database lang public resources routes storage/framework/views tests

# `git clean` может снести пустые каталоги каркаса — восстанавливаем обязательные.
run mkdir -p \
    "$APP_DIR/bootstrap/cache" \
    "$APP_DIR/storage/app/public" \
    "$APP_DIR/storage/framework/cache/data" \
    "$APP_DIR/storage/framework/sessions" \
    "$APP_DIR/storage/framework/views" \
    "$APP_DIR/storage/logs"

# ------------------------------------------------------------- PHP-пакеты
log "4/10 composer install --no-dev"

run env COMPOSER_MEMORY_LIMIT=-1 composer install \
    --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    --working-dir="$APP_DIR"

# ------------------------------------------------------------ фронтенд
log "5/10 npm ci + build"

if ((SKIP_NPM_CI)); then
    warn "--skip-npm-ci: пропускаю npm ci (использую текущий node_modules)."
else
    run npm --prefix "$APP_DIR" ci --no-audit --no-fund
fi

run rm -rf "$APP_DIR/public/build"

# 2 ГБ RAM: Vite падает по памяти без поднятого heap (см. PROGRESS 2026-11-27).
run env NODE_OPTIONS="--max-old-space-size=${NODE_HEAP_MB}" \
    npm --prefix "$APP_DIR" run build

MANIFEST="$APP_DIR/public/build/manifest.json"

if ((DRY_RUN)); then
    info "[dry-run] проверка ${MANIFEST}"
elif [[ ! -s "$MANIFEST" ]]; then
    die "Сборка не создала ${MANIFEST} — ассеты не обновлены"
else
    info "Ассеты: $(find "$APP_DIR/public/build/assets" -type f | wc -l) файлов, манифест на месте"
fi

# ------------------------------------------------------------- миграции
log "6/10 Миграции"

artisan migrate --force --no-interaction

# ---------------------------------------------------------------- .env
log "7/10 .env: ASSET_URL и APP_VERSION"

env_set ASSET_URL "/"
env_set APP_VERSION "$NEW_SHA"
# План волны 37 §1.4: релиз в Sentry совпадает с /health.
env_set SENTRY_RELEASE "$NEW_SHA"

# --------------------------------------------------------------- кэши
log "8/10 optimize:clear → optimize"

artisan optimize:clear
artisan optimize

# --------------------------------------------------------------- права
log "9/10 Права и рестарты"

if ((!DRY_RUN)); then
    for dir in "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"; do
        [[ -d "$dir" ]] || die "Нет каталога ${dir} — сломан каркас, разбираться вручную"
    done

    chown -R "${APP_USER}:${APP_USER}" "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" ||
        warn "chown storage/bootstrap не удался (владелец уже ${APP_USER}?)"

    if [[ -d "$APP_DIR/public/build" ]]; then
        chown -R "${APP_USER}:${APP_USER}" "$APP_DIR/public/build" ||
            warn "chown public/build не удался"
    fi

    chmod -R ug+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache" ||
        warn "chmod storage/bootstrap не удался"
fi

# Horizon перезапускается сам после terminate; Reverb — через supervisor.
artisan horizon:terminate || warn "horizon:terminate не сработал"
run "$SUPERVISORCTL" restart "$REVERB_PROGRAM" || warn "Не удалось перезапустить ${REVERB_PROGRAM}"
run systemctl reload "$PHP_FPM_SERVICE"

artisan up

# ------------------------------------------------------------------ smoke
log "10/10 Smoke"

smoke() {
    local path="$1"
    local expected="$2"
    local url="${BASE_URL}${path}"
    local code

    if ((DRY_RUN)); then
        info "[dry-run] ${url} → ожидаем ${expected}"

        return 0
    fi

    code="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 20 "$url" || echo 000)"

    if [[ "$code" == "$expected" ]]; then
        info "OK   ${code}  ${path}"
    else
        err "FAIL ${code} (ожидали ${expected})  ${path}"

        return 1
    fi
}

smoke_fail=0
smoke "/up" "200" || smoke_fail=1
smoke "/health" "200" || smoke_fail=1
smoke "/login" "200" || smoke_fail=1
smoke "/posts" "200" || smoke_fail=1
smoke "/notifications" "302" || smoke_fail=1
smoke "/api/v1/posts" "200" || smoke_fail=1
smoke "/build/manifest.json" "200" || smoke_fail=1
smoke "/media/nosuch.png" "404" || smoke_fail=1

if ((!DRY_RUN)); then
    health_version="$(curl -sS --max-time 20 "${BASE_URL}/health" 2>/dev/null |
        grep -o '"version":"[^"]*"' | head -1 | cut -d'"' -f4 || true)"
    info "/health version: ${health_version:-<нет>} (ожидали ${NEW_SHA})"

    horizon_state="$( (cd "$APP_DIR" && "$PHP_BIN" artisan horizon:status 2>/dev/null) || true)"
    info "Horizon: ${horizon_state:-<нет ответа>}"

    supervisor_state="$("$SUPERVISORCTL" status "$HORIZON_PROGRAM" "$REVERB_PROGRAM" 2>/dev/null || true)"

    if [[ -n "$supervisor_state" ]]; then
        printf '%s\n' "$supervisor_state" | sed 's/^/    /'
    else
        warn "supervisorctl status недоступен"
    fi
fi

log "Готово: ${PREV_SHA} → ${NEW_SHA}"

if ((!DRY_RUN)) && [[ -n "$LOG_FILE" ]]; then
    info "Лог: ${LOG_FILE}"
    info "Бэкап БД: ${DUMP_FILE:-—}"
    info "Откат: git -C ${APP_DIR} reset --hard ${PREV_SHA} → composer install --no-dev -o → npm ci && npm run build → artisan optimize → рестарты"
fi

if ((smoke_fail)); then
    err "Smoke не прошёл полностью — проверьте логи: ${LOG_FILE:-journalctl -u ${PHP_FPM_SERVICE}}"
    exit 2
fi
