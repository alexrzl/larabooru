# Makefile — команды окружения (docs/dev-phase-01.md 1.1.4)
#
# Работает и в CI/Linux, и на Windows (после `winget install ezwinports.make`).
# Рецепты — однострочные, без bash-специфики.

DC = docker compose

.PHONY: help up down restart build rebuild ps logs shell migrate fresh seed test pint stan tsc npm-dev npm-build pg-extensions

help:
	@echo "make up            — поднять окружение (docker compose up -d)"
	@echo "make down          — остановить окружение"
	@echo "make build         — собрать образы"
	@echo "make rebuild       — пересобрать образы без кэша"
	@echo "make ps            — статус контейнеров"
	@echo "make logs          — логи всех сервисов"
	@echo "make shell         — bash внутри контейнера app"
	@echo "make migrate       — php artisan migrate"
	@echo "make fresh         — php artisan migrate:fresh --seed"
	@echo "make test          — php artisan test"
	@echo "make pint          — Pint (исправление стиля)"
	@echo "make stan          — PHPStan"
	@echo "make tsc           — TypeScript без эмита (tsc --noEmit)"
	@echo "make npm-dev       — поднять сервис vite (dev-сервер уже запускается командой сервиса)"
	@echo "make npm-build     — сборка фронтенда"
	@echo "make pg-extensions — включить pg_trgm в текущей БД"

up:
	$(DC) up -d

down:
	$(DC) down

restart:
	$(DC) restart

build:
	$(DC) build

rebuild:
	$(DC) build --no-cache

ps:
	$(DC) ps

logs:
	$(DC) logs -f

shell:
	$(DC) exec app bash

migrate:
	$(DC) exec app php artisan migrate

fresh:
	$(DC) exec app php artisan migrate:fresh --seed

test:
	$(DC) exec -e APP_ENV=testing -e DB_DATABASE=larabooru_develop_test app php artisan test

pint:
	$(DC) exec app vendor/bin/pint

stan:
	$(DC) exec app vendor/bin/phpstan analyse

tsc:
	$(DC) exec vite npm run tsc

npm-dev:
	$(DC) up -d vite

npm-build:
	$(DC) exec vite npm run build

pg-extensions:
	$(DC) exec postgres psql -U larabooru -d larabooru_develop -c "CREATE EXTENSION IF NOT EXISTS pg_trgm;"
