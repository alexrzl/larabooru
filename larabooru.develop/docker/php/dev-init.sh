#!/bin/sh
# ==============================================================================
# Dev-entrypoint (D6/D18 ревью 2026-11-28).
#
# `vendor` и `storage/framework` в dev — named volumes (а не bind-mount Windows:
# тысячи stat/read на запрос). Пустой том не содержит подкаталогов, а Blade
# требует существующий `storage/framework/views` («Please provide a valid cache
# path», Н22). Скрипт создаёт рантайм-каталоги, ставит umask 022 и запускает
# переданную команду.
#
# Использование в docker-compose.yml:
#   command: sh /usr/local/bin/dev-init.sh php-fpm
# ==============================================================================
set -e

mkdir -p \
    storage/framework/views \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/logs \
    storage/app/media \
    storage/app/private \
    bootstrap/cache

# Тома создаются от root, а php-fpm работает под www-data: без chown рабочий
# не сможет писать скомпилированные Blade-вьюхи («Please provide a valid cache
# path»/tempnam). На bind-mount Windows chown — no-op, ошибку игнорируем.
if [ "$(id -u)" = "0" ]; then
    chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
fi

chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

umask 022

exec "$@"
