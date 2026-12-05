#!/usr/bin/env bash
#
# Стенд: отдельное дерево для тестов (`/var/www/larabooru-test`).
#
# Зачем отдельное дерево: на стенде прод-зависимости (`composer install
# --no-dev`), а Pest/PHPUnit — dev-зависимости. Ставить их в прод-vendor нельзя
# (меняет боевой автолоад и образ), поэтому тесты идут из копии того же
# коммита со своим vendor.
#
# Что делает:
#   1) клонирует/синхронизирует тестовое дерево с `origin/main` деплоя;
#   2) копирует `.env` (креды БД стенда) и `public/build` (иначе `@vite`
#      роняет страницы: манифеста в git нет);
#   3) создаёт storage-каталоги и владельца `www-data`;
#   4) `composer install` с dev-зависимостями.
#
# Запуск (от root, один раз и после каждой выкладки):
#   bash /var/www/larabooru/larabooru.develop/scripts/stand-test-setup.sh
#
# Переменные: APP_DIR, TEST_ROOT, RUN_USER.

set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/larabooru/larabooru.develop}"
TEST_ROOT="${TEST_ROOT:-/var/www/larabooru-test}"
TEST_APP="$TEST_ROOT/larabooru.develop"
RUN_USER="${RUN_USER:-www-data}"

say() { printf '==> %s\n' "$*"; }
fail() { printf 'ОТКАЗ: %s\n' "$*" >&2; exit 1; }

[[ -f "$APP_DIR/artisan" ]] || fail "Нет приложения: $APP_DIR"

# Скрипт деструктивный (git reset --hard, chown -R, rm -rf) и работает от root:
# защищаемся от опечаток в TEST_ROOT, которые задели бы прод-дерево.
[[ "$TEST_ROOT" == /* ]] || fail "TEST_ROOT должен быть абсолютным: $TEST_ROOT"
[[ "$TEST_ROOT" != "/" ]] || fail "TEST_ROOT не может быть /"
[[ "$TEST_ROOT" != "$APP_DIR" ]] || fail "TEST_ROOT не должен совпадать с приложением"
[[ "$APP_DIR" != "$TEST_ROOT"/* ]] || fail "APP_DIR не должен быть внутри TEST_ROOT"
[[ "$TEST_ROOT" != "$APP_DIR"/* ]] || fail "TEST_ROOT не должен быть внутри APP_DIR"

SOURCE_REPO="$(git -C "$APP_DIR" rev-parse --show-toplevel)"

# root на чужом репозитории получает "dubious ownership" — разрешаем явно.
if [[ "$(id -u)" -eq 0 ]]; then
    git config --global --add safe.directory "$TEST_ROOT" 2>/dev/null || true
fi

if [[ ! -d "$TEST_ROOT/.git" ]]; then
    say "Клонирую $SOURCE_REPO → $TEST_ROOT"
    git clone --quiet "$SOURCE_REPO" "$TEST_ROOT"
fi

say "Синхронизирую тестовое дерево с origin/main"
git -C "$TEST_ROOT" fetch --quiet origin main
git -C "$TEST_ROOT" reset --hard --quiet origin/main

say "Копирую .env и собранные ассеты (нужны для @vite в тестах)"
install -m 600 "$APP_DIR/.env" "$TEST_APP/.env"

# В тестовом дереве .env должен смотреть на тестовую БД и testing-окружение:
# иначе случайный artisan-запрос ушёл бы в прод-базу с прод-кредами.
sed -i 's/^APP_ENV=.*/APP_ENV=testing/' "$TEST_APP/.env"
sed -i 's/^DB_DATABASE=.*/DB_DATABASE=larabooru_develop_test/' "$TEST_APP/.env"

grep -q '^APP_ENV=testing$' "$TEST_APP/.env" || echo 'APP_ENV=testing' >>"$TEST_APP/.env"
grep -q '^DB_DATABASE=larabooru_develop_test$' "$TEST_APP/.env" \
    || echo 'DB_DATABASE=larabooru_develop_test' >>"$TEST_APP/.env"

if [[ -f "$APP_DIR/public/build/manifest.json" ]]; then
    rm -rf "$TEST_APP/public/build"
    cp -a "$APP_DIR/public/build" "$TEST_APP/public/build"
else
    echo "ВНИМАНИЕ: у прод-приложения нет public/build — страницы в тестах упадут на @vite" >&2
fi

say "Готовлю storage"
mkdir -p \
    "$TEST_APP/storage/framework/cache/data" \
    "$TEST_APP/storage/framework/sessions" \
    "$TEST_APP/storage/framework/views" \
    "$TEST_APP/storage/logs"

if [[ "$(id -u)" -eq 0 ]]; then
    chown -R "$RUN_USER:$RUN_USER" "$TEST_ROOT"
fi

say "composer install (с dev-зависимостями) — может занять несколько минут"
if [[ "$(id -u)" -eq 0 ]]; then
    sudo -u "$RUN_USER" env HOME=/tmp COMPOSER_MEMORY_LIMIT=1536M \
        composer install --no-interaction --prefer-dist --optimize-autoloader \
        --working-dir="$TEST_APP"
else
    HOME=/tmp COMPOSER_MEMORY_LIMIT=1536M \
        composer install --no-interaction --prefer-dist --optimize-autoloader \
        --working-dir="$TEST_APP"
fi

say "Готово: $TEST_APP ($(git -C "$TEST_ROOT" rev-parse --short HEAD))"
say "Запуск тестов: sudo -u $RUN_USER env HOME=/tmp bash $TEST_APP/scripts/test-stand.sh"
