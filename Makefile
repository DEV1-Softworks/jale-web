# Jale: local development with Docker Compose, and production on one server.
#
#   make up      build, install, migrate and start everything
#   make test    run the test suite against PostgreSQL
#   make check   lint, static analysis and tests (what CI runs)
#   make deploy  update the production server (see docs/deploy.md)
#   make help    list every target

SHELL := /bin/sh
.DEFAULT_GOAL := help

COMPOSE := docker compose

# The containers run as the host user, so files they write belong to you.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

# ONCE: a one-off container, usable before the stack is up.
# EXEC: the running app container.
ONCE := $(COMPOSE) run --rm --no-deps app
EXEC := $(COMPOSE) exec -T app

# Tests use their own database, the array cache and the sync queue (phpunit.xml).
TEST_ENV := -e DB_CONNECTION=pgsql -e DB_DATABASE=jale_test

# Production. PROD runs on the server; `make deploy` runs on your machine and
# reaches the server over SSH.
#
# When the server's .env names a second site (SHARED_SITE_NAME), the same
# Caddy serves it too: docs/deploy.md, "Sharing the server".
SHARED_SITE := $(strip $(shell sed -n 's/^SHARED_SITE_NAME=//p' .env 2>/dev/null))
PROD := docker compose -f compose.prod.yaml $(if $(SHARED_SITE),-f compose.shared-host.yaml)
DEPLOY_HOST ?=
DEPLOY_PATH ?= /srv/jale
DEPLOY_REF ?= master

.PHONY: help up down restart ps logs sh install assets migrate fresh test lint lint-fix analyse audit check
.PHONY: deploy prod-up prod-down prod-ps prod-logs prod-backup prod-restore

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "} {printf "  make %-13s %s\n", $$1, $$2}'

.env:
	cp .env.example .env

up: .env ## Build, install, migrate and start everything (http://localhost:8000)
	$(COMPOSE) build
	$(ONCE) composer install --no-interaction --prefer-dist
	@if grep -q '^APP_KEY=$$' .env; then $(ONCE) php artisan key:generate --ansi; fi
	$(ONCE) sh -c 'npm ci && npm run build'
	$(COMPOSE) up --detach --wait
	$(EXEC) php artisan migrate --force
	@echo
	@echo "  Jale     http://localhost:8000"
	@echo "  Mailpit  http://localhost:8025"

down: ## Stop everything (data is kept)
	$(COMPOSE) down

restart: ## Restart the app, the queue worker and the scheduler
	$(COMPOSE) restart app queue scheduler

ps: ## Show the state of every service
	$(COMPOSE) ps

logs: ## Follow the logs of every service
	$(COMPOSE) logs --follow --tail=100

sh: ## Open a shell in the app container
	$(COMPOSE) exec app sh

install: ## Install PHP and Node dependencies
	$(EXEC) composer install --no-interaction --prefer-dist
	$(EXEC) npm ci

assets: ## Build the front-end assets
	$(EXEC) npm run build

migrate: ## Run pending migrations
	$(EXEC) php artisan migrate --force

fresh: ## Drop every table, migrate and seed (local data is lost)
	$(EXEC) php artisan migrate:fresh --seed --force

test: ## Run the tests against PostgreSQL
	$(COMPOSE) exec -T $(TEST_ENV) app php artisan test

lint: ## Check the code style (Pint)
	$(EXEC) vendor/bin/pint --test

lint-fix: ## Fix the code style (Pint)
	$(EXEC) vendor/bin/pint

analyse: ## Run static analysis (Larastan, level 9)
	$(EXEC) vendor/bin/phpstan analyse --no-progress --memory-limit=1G

audit: ## Check dependencies for known vulnerabilities
	$(EXEC) composer audit --no-interaction
	$(EXEC) npm audit --audit-level=high

check: lint analyse test ## Lint, static analysis and tests (what CI runs)

# ---- production (docs/deploy.md) ----------------------------------------------

deploy: ## From your machine: put DEPLOY_REF on the server and restart it
	@test -n "$(DEPLOY_HOST)" || { echo "Usage: make deploy DEPLOY_HOST=user@server [DEPLOY_REF=master] [DEPLOY_PATH=/srv/jale]"; exit 1; }
	ssh "$(DEPLOY_HOST)" 'set -e; cd "$(DEPLOY_PATH)"; git fetch --tags --prune origin; git checkout --detach "$$(git rev-parse --verify --quiet "origin/$(DEPLOY_REF)^{commit}" || git rev-parse --verify "$(DEPLOY_REF)^{commit}")"; git log -1 --oneline; make prod-up'

prod-up: ## On the server: build, back up the database, migrate and start
	@test -f .env || { echo "There is no .env here. docs/deploy.md lists what it must hold."; exit 1; }
	@if [ -n '$(SHARED_SITE)' ]; then docker network inspect shared-host > /dev/null 2>&1 || docker network create shared-host; fi
	$(PROD) build
	$(PROD) up --detach --wait postgres redis
	$(PROD) run --rm backup once
	$(PROD) run --rm --no-deps app php artisan migrate --force
	$(PROD) up --detach --wait --remove-orphans
	$(PROD) ps

prod-down: ## On the server: stop everything (data and certificates are kept)
	$(PROD) down

prod-ps: ## On the server: show the state of every service
	$(PROD) ps

prod-logs: ## On the server: follow the logs of every service
	$(PROD) logs --follow --tail=100

prod-backup: ## On the server: back up the database now, into ./backups
	$(PROD) run --rm backup once

prod-restore: ## On the server: REPLACE the database with FILE=jale-....sql.gz (needs CONFIRM=yes)
	@test -n "$(FILE)" || { echo "Usage: make prod-restore FILE=jale-20261208T060000Z.sql.gz CONFIRM=yes"; ls -1 backups 2>/dev/null; exit 1; }
	@test "$(CONFIRM)" = "yes" || { echo "This replaces the current database with $(FILE). Add CONFIRM=yes to go on."; exit 1; }
	$(PROD) stop app queue scheduler
	$(PROD) run --rm backup restore "/backups/$(notdir $(FILE))"
	$(PROD) start app queue scheduler
