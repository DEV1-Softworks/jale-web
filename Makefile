# Jale: local development with Docker Compose.
#
#   make up      build, install, migrate and start everything
#   make test    run the test suite against PostgreSQL
#   make check   lint, static analysis and tests (what CI runs)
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

.PHONY: help up down restart ps logs sh install assets migrate fresh test lint lint-fix analyse audit check

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*## "} {printf "  make %-10s %s\n", $$1, $$2}'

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
