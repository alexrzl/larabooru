# syntax=docker/dockerfile:1

# ==============================================================================
# Имиджборд Larabooru — Docker-образ (TZ_DEVELOPER.md 1.4.1, docs/dev-phase-01.md 1.1)
#
# Стадии:
#   base   — PHP 8.4-fpm + системные зависимости медиа-стека
#   dev    — base + Xdebug (локальная разработка)
#   assets — base + Node: сборка фронтенда внутри сборки образа (нужен PHP: Wayfinder)
#   prod   — base без Xdebug, production-зависимости, ассеты из стадии assets,
#            entrypoint (ожидание БД, миграции, кэши) и CMD php-fpm
# ==============================================================================

FROM php:8.4-fpm-bookworm@sha256:54ce0ded7582385bf6b522aff920d2eff5ec60da9476d8c52ce6aa69c9c5c7cb AS base

# Версии расширений пиннуются (С24 пост-ревью): `pecl install imagick redis` без
# версии зависел от канала pecl.php.net и делал образ невоспроизводимым — в сборке
# 2026-11-24 канал ответил «No releases available for package», и сборка упала.
ARG IMAGICK_VERSION=3.8.1
ARG PHPREDIS_VERSION=6.3.0

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/composer

# Системные зависимости (TZ_DEVELOPER.md 1.4.1):
#   imagemagick (AVIF/HEIC/CMYK/ICC), ffmpeg + ffprobe, libvips, exiftool
# Плюс библиотеки и dev-заголовки для сборки PHP-расширений.
# Внимание: mbstring и fileinfo уже включены в официальном образе php:8.4-fpm,
# их повторная сборка через docker-php-ext-install не нужна (и требует libonig/libmagickwand).
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        curl \
        unzip \
        zip \
        pkg-config \
        imagemagick \
        libmagickwand-dev \
        ffmpeg \
        libvips42 \
        libimage-exiftool-perl \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libavif-dev \
        libheif-dev \
        libzip-dev \
        libicu-dev \
        libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" exif gd intl pdo_pgsql zip opcache pcntl posix \
    && curl -fsSL "https://github.com/Imagick/imagick/archive/refs/tags/${IMAGICK_VERSION}.tar.gz" -o /tmp/imagick.tar.gz \
    && mkdir -p /tmp/imagick \
    && tar -xzf /tmp/imagick.tar.gz -C /tmp/imagick --strip-components=1 \
    && cd /tmp/imagick && phpize && ./configure && make -j"$(nproc)" && make install \
    && docker-php-ext-enable imagick \
    && cd / \
    && curl -fsSL "https://github.com/phpredis/phpredis/archive/refs/tags/${PHPREDIS_VERSION}.tar.gz" -o /tmp/redis.tar.gz \
    && mkdir -p /tmp/redis \
    && tar -xzf /tmp/redis.tar.gz -C /tmp/redis --strip-components=1 \
    && cd /tmp/redis && phpize && ./configure && make -j"$(nproc)" && make install \
    && docker-php-ext-enable redis \
    && cd / \
    && rm -rf /tmp/imagick /tmp/redis /tmp/imagick.tar.gz /tmp/redis.tar.gz \
    && apt-get -y upgrade \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Политика ImageMagick (С16 пост-ревью): Debian-файл оставляет опасные кодеры
# (MVG/MSL/PS/PDF) разрешёнными — заменяем своим: те же ресурсные лимиты плюс
# запрет векторных, сетевых и indirect-read форматов.
COPY docker/php/imagemagick-policy.xml /etc/ImageMagick-6/policy.xml

# Composer из официального образа (digest — С24 пост-ревью: плавающие теги
# делали сборку невоспроизводимой)
COPY --from=composer:2@sha256:cd3a90dc5624c59a2f9ddf80dad08569f06416db31de519024f249d63bca554b /usr/bin/composer /usr/bin/composer

# Общие настройки PHP (лимиты загрузки по ADR-0014: 500 МБ видео)
COPY docker/php/conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

# ------------------------------------------------------------------------------
# dev: Xdebug для локальной отладки
# ------------------------------------------------------------------------------
FROM base AS dev

RUN pecl install xdebug && docker-php-ext-enable xdebug

# Node.js нужен Vite dev-серверу: vite-плагин Wayfinder вызывает
# `php artisan wayfinder:generate`, то есть требует полноценного PHP-окружения
# (расширения, platform_check.php composer'а).
RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        ca-certificates \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

# ------------------------------------------------------------------------------
# assets: сборка фронтенда внутри сборки образа
#
# Vite-плагин Wayfinder вызывает `php artisan wayfinder:generate`, поэтому стадии
# нужен и PHP (base), и Node. Раньше ассеты собирались на хосте ДО `docker build`
# — из-за этого prod-образ не воспроизводился из чистого клона (Д8 пост-ревью).
# В prod-стадию отсюда попадает только `public/build`.
# ------------------------------------------------------------------------------
FROM base AS assets

# Node — копированием из официального образа (без `curl | bash`, С24 пост-ревью).
COPY --from=node:22-bookworm-slim@sha256:be979e5523c76fa4d5ca4ebd3099078f220aa47ec39c48ad5b5df9314debd6eb /usr/local /usr/local

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts

COPY . .

# laravel-vite-plugin требует «увидеть» приложение (.env/APP_KEY) — создаём
# временный .env только в этой стадии: в prod-образ он не попадает.
# Каталоги рантайма создаём явно: `config/view.php` берёт `realpath(storage_path('framework/views'))`,
# и без каталога Blade падает с «Please provide a valid cache path» (Н22 пост-ревью).
# `wayfinder:generate` вызывается и плагином Vite, но здесь — явно, чтобы ошибка
# генерации типов была видна в логе сборки, а не только внутри плагина.
RUN mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs bootstrap/cache \
    && cp .env.example .env \
    && php artisan key:generate --ansi \
    && php artisan wayfinder:generate --with-form \
    && npm ci \
    && npm run build

# ------------------------------------------------------------------------------
# prod: без Xdebug, только production-зависимости
#
# Ассеты берутся из стадии assets (в контексте их может не быть: `public/build`
# в .gitignore), поэтому образ собирается из чистого клона.
# ------------------------------------------------------------------------------
FROM base AS prod

# С25 пост-ревью: убираем из рантайма сборочные зависимости — заголовки `-dev`,
# `pkg-config`/`pkgconf` и `git`. Скомпилированные расширения (`*.so`) и
# рантайм-библиотеки остаются: purge без `--auto-remove` их не трогает (autoremove
# рискован — он снёс бы библиотеки, от которых зависят делегаты Imagick, например
# libheif1 для HEIC). Часть транзитивных `-dev`-пакетов (libopenexr-dev,
# x11proto-*, autotools-dev, dpkg-dev) остаётся — их снимает только полное
# разделение на стадии builder/runtime, это отдельная задача.
RUN apt-get purge -y \
        git \
        pkg-config \
        pkgconf \
        pkgconf-bin \
        libmagickwand-dev \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libavif-dev \
        libheif-dev \
        libzip-dev \
        libicu-dev \
        libpq-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/conf.d/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

COPY . .

# Ассеты — из стадии assets.
COPY --from=assets /var/www/html/public/build ./public/build

# `package:discover` — явно (С33): раньше срабатывал побочным эффектом
# `composer dump-autoload` при `--no-scripts`. `public-shared` — точка монтирования
# общего тома, из которого nginx раздаёт статику (владелец — www-data, чтобы
# entrypoint мог наполнять том под непривилегированным пользователем).
#
# Composer удаляем ТОЛЬКО после последнего использования: purge выше пытался
# убрать /usr/local/bin/composer, а бинарник лежит в /usr/bin — в prod-образе
# от 2026-11-25 он оставался. COMPOSER_HOME с кэшем тоже не нужен.
RUN composer dump-autoload --no-dev --no-scripts --classmap-authoritative \
    && mkdir -p storage/framework/views storage/framework/cache/data storage/framework/sessions storage/logs bootstrap/cache \
    && php artisan package:discover --ansi \
    && mkdir -p public-shared \
    && chown -R www-data:www-data public public-shared storage bootstrap/cache \
    && rm -f /usr/bin/composer /usr/local/bin/composer \
    && rm -rf /composer

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

USER www-data

# Entrypoint: ожидание БД → миграции → кэши (при RUN_MIGRATIONS=true) → команда.
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
