# syntax=docker/dockerfile:1

# ==============================================================================
# Имиджборд Moebooru — Docker-образ (TZ_DEVELOPER.md 1.4.1, docs/dev-phase-01.md 1.1)
#
# Стадии:
#   base   — PHP 8.4-fpm + системные зависимости медиа-стека
#   dev    — base + Xdebug (локальная разработка)
#   assets — сборка фронтенда (Node)
#   prod   — base без Xdebug, только production-зависимости
# ==============================================================================

FROM php:8.4-fpm-bookworm AS base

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
    && pecl install imagick redis \
    && docker-php-ext-enable imagick redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Composer из официального образа
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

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
# prod: без Xdebug, только production-зависимости
#
# ВАЖНО: фронтенд собирается ДО сборки образа (`npm run build` в CI или локально),
# потому что vite-плагин @laravel/vite-plugin-wayfinder вызывает
# `php artisan wayfinder:generate` и требует полноценного PHP-окружения.
# Собранные ассеты попадают в образ из контекста (`public/build`, см. .dockerignore).
# ------------------------------------------------------------------------------
FROM base AS prod

COPY docker/php/conf.d/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

COPY . .

RUN composer dump-autoload --no-dev --classmap-authoritative \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
