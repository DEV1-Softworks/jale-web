#!/bin/sh
# Runs before the web server, the queue worker and the scheduler in production.
#
# The settings arrive as environment variables when the container starts, so
# the caches that depend on them are built here and not in the image.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

exec "$@"
