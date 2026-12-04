#!/usr/bin/env bash
set -euo pipefail
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private
chown -R www-data:www-data storage bootstrap/cache
runuser -u www-data -- php artisan config:clear
runuser -u www-data -- php artisan package:discover
runuser -u www-data -- php artisan migrate --force
exec docker-php-entrypoint "$@"
