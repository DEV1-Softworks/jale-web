# syntax=docker/dockerfile:1

# One image for the web server, the queue worker and the scheduler.
#
# FrankenPHP is Caddy with PHP built in. Locally it serves plain HTTP on :8000;
# the same server gets automatic HTTPS in production by changing SERVER_NAME.

FROM node:22.23.5-bookworm-slim AS node
FROM composer:2.11.3 AS composer

FROM dunglas/frankenphp:1.14.1-php8.4 AS dev

RUN install-php-extensions \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        redis \
        zip

# Composer needs git and unzip; curl is used by the health check.
RUN apt-get update \
    && apt-get install -y --no-install-recommends curl git unzip \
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

COPY docker/Caddyfile /etc/frankenphp/Caddyfile

USER app
WORKDIR /app

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
