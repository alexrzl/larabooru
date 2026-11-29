#!/bin/sh
# ==============================================================================
# Entrypoint prod-образа (TZ_DEVELOPER.md ФАЗА 12; Д8, С33, Н18 пост-ревью 2026-11-23).
#
# По умолчанию просто выполняет переданную команду (`php-fpm`, `horizon`, `reverb:start`).
# Если задан RUN_MIGRATIONS=true (только сервис `app` в docker-compose.prod.yml):
#   1) ждём доступности PostgreSQL (PDO, до DB_WAIT_ATTEMPTS попыток по 2 с);
#   2) `migrate --force` — схема всегда соответствует образу;
#   3) `storage:link` — если симлинка ещё нет;
#   4) `optimize` — кэш конфига/роутов/вью/событий (Н18: без него prod работал без кэшей);
#   5) выкладываем `public/` в общий том, откуда nginx раздаёт статику;
#   6) `exec` переданной команды.
# Миграции выполняются только в одном контейнере — параллельного запуска нет.
# ==============================================================================
set -e

# D18 ревью 2026-11-28: файлы рантайма не должны быть group/world-writable.
umask 022

PUBLIC_SHARED="${PUBLIC_SHARED:-/var/www/html/public-shared}"

log() {
    echo "[entrypoint] $*"
}

# Каталоги рантайма: `config/view.php` использует realpath(storage/framework/views),
# поэтому каталог обязан существовать до первого рендера Blade (Н22 пост-ревью).
mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

wait_for_database() {
    log "ждём PostgreSQL ${DB_HOST:-postgres}:${DB_PORT:-5432}/${DB_DATABASE:-}"

    attempt=0

    until php -r '
        try {
            new PDO(
                sprintf(
                    "pgsql:host=%s;port=%s;dbname=%s",
                    getenv("DB_HOST") ?: "postgres",
                    getenv("DB_PORT") ?: "5432",
                    getenv("DB_DATABASE") ?: ""
                ),
                getenv("DB_USERNAME") ?: null,
                getenv("DB_PASSWORD") ?: null
            );
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    ' >/dev/null 2>&1; do
        attempt=$((attempt + 1))

        if [ "$attempt" -ge "${DB_WAIT_ATTEMPTS:-60}" ]; then
            log "БД не ответила за $((attempt * 2)) с — выходим"
            exit 1
        fi

        sleep 2
    done

    log "БД доступна (попыток: ${attempt})"
}

publish_public() {
    if [ ! -d "$PUBLIC_SHARED" ]; then
        return
    fi

    log "обновляем общий том public для nginx"
    rm -rf "${PUBLIC_SHARED:?}"/* 2>/dev/null || true
    cp -a /var/www/html/public/. "$PUBLIC_SHARED"/ 2>/dev/null \
        || log "не удалось обновить общий том public (nginx может отдавать старую статику)"
}

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    # D12 ревью 2026-11-28: пустые ключи Reverb раньше давали «молча не
    # работающий» real-time — сервер Reverb завершался сразу после старта.
    if [ "${BROADCAST_CONNECTION:-}" = "reverb" ] && [ -z "${REVERB_APP_KEY:-}" ]; then
        log "REVERB_APP_KEY пуст: Reverb не запустится. Сгенерируйте ключи (openssl rand -hex 16) — см. docs/deploy.md"
        exit 1
    fi

    wait_for_database

    log "применяем миграции"
    php artisan migrate --force

    if [ ! -e public/storage ]; then
        log "создаём симлинк public/storage"
        php artisan storage:link || log "storage:link не удался (не критично)"
    fi

    log "собираем кэши (config/route/view/events)"
    php artisan optimize

    publish_public
fi

log "запускаем: $*"
exec "$@"
