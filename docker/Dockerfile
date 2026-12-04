# syntax=docker/dockerfile:1

# One image for the web server, the queue worker and the scheduler.
#
# FrankenPHP is Caddy with PHP built in. Locally it serves plain HTTP on :8000;
# the same server gets automatic HTTPS in production by changing SERVER_NAME.
#
# Targets:
#   dev   the code is bind-mounted; Composer and Node are in the image
#   prod  the code, its dependencies and the built assets are in the image

FROM node:22.23.5-bookworm-slim AS node
FROM composer:2.11.3 AS composer

# ---- what both targets share -------------------------------------------------
FROM dunglas/frankenphp:1.14.1-php8.4 AS base

RUN install-php-extensions \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        redis \
        sockets \
        zip

# curl is used by the health check.
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

COPY docker/Caddyfile /etc/frankenphp/Caddyfile

WORKDIR /app

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]

# ---- development -------------------------------------------------------------
FROM base AS dev

# Composer needs git and unzip.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

# Node and npm build the front-end assets (Vite). Nothing serves with Node.
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Run as the host user, so files written to the bind mount (vendor,
# node_modules, storage) belong to the developer and not to root. The Makefile
# passes the ids; --non-unique tolerates an id the image already uses.
ARG UID=1000
ARG GID=1000
RUN groupadd --non-unique --gid "${GID}" app \
    && useradd --non-unique --uid "${UID}" --gid "${GID}" --create-home --shell /bin/sh app \
    && chown -R app:app /data/caddy /config/caddy

USER app

# ---- production: PHP dependencies, without the development ones ----------------
FROM base AS vendor

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

# The lock file first: this layer is rebuilt only when a dependency changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress --prefer-dist

# .dockerignore keeps .env files, tests, node_modules and local caches out.
COPY . .
RUN mkdir -p bootstrap/cache storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --classmap-authoritative --no-scripts --no-interaction \
    && php artisan package:discover --ansi

# ---- production: built assets --------------------------------------------------
FROM node AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources resources
# Tailwind also reads the classes of Laravel's pagination views.
COPY --from=vendor /app/vendor/laravel/framework/src/Illuminate/Pagination/resources/views vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN npm run build

# ---- production ----------------------------------------------------------------
FROM base AS prod

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/production.ini "$PHP_INI_DIR/conf.d/zz-jale.ini"

# An unprivileged user. Caddy keeps its certificates in /data/caddy, which is a
# volume in compose.prod.yaml.
RUN groupadd --gid 1000 app \
    && useradd --uid 1000 --gid 1000 --create-home --shell /bin/sh app \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R app:app /data/caddy /config/caddy \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp

COPY --from=vendor --chown=app:app /app /app
COPY --from=assets --chown=app:app /app/public/build /app/public/build
COPY --chmod=0755 docker/entrypoint.prod.sh /usr/local/bin/jale-entrypoint

USER app

ENTRYPOINT ["jale-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
