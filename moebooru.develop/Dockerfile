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
    && docker-php-ext-install -j"$(nproc)" exif gd intl pdo_pgsql zip opcache \
    && pecl install imagick \
    && docker-php-ext-enable imagick \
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

COPY docker/php/conf.d/dev.ini /usr/local/etc/php/conf.d/zz-dev.ini

# ------------------------------------------------------------------------------
# assets: сборка фронтенда (Vite + Svelte)
#
# FROM base — нужны PHP-расширения медиа-стека (ext-exif и др.), иначе
# `composer install` не проходит по platform-требованиям.
# PHP нужен и потому, что vite-плагин @laravel/vite-plugin-wayfinder при сборке
# выполняет `php artisan wayfinder:generate --with-form`.
# ------------------------------------------------------------------------------
FROM base AS assets

RUN apt-get update && apt-get install -y --no-install-recommends \
        curl \
        ca-certificates \
    && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# vendor нужен, чтобы работал `php artisan wayfinder:generate`
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .

RUN cp .env.example .env \
    && php artisan key:generate --ansi \
    && composer dump-autoload --no-interaction \
    && npm ci \
    && npm run build

# ------------------------------------------------------------------------------
# prod: без Xdebug, только production-зависимости
# ------------------------------------------------------------------------------
FROM base AS prod

COPY docker/php/conf.d/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

COPY . .
COPY --from=assets /var/www/html/public/build ./public/build

RUN composer dump-autoload --no-dev --classmap-authoritative \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
