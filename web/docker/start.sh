#!/bin/sh
# Settings come from the server when the container starts, never from the image.
set -e
php artisan config:cache --no-interaction >/dev/null
php artisan route:cache --no-interaction >/dev/null
php artisan view:cache --no-interaction >/dev/null
exec "$@"
