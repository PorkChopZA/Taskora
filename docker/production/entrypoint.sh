#!/bin/sh
# Production containers (ADR-25): cache configuration from the environment, then run the command.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

exec "$@"
