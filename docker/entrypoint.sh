#!/bin/sh
# Runs when the container starts (app and scheduler).
set -e
cd /var/www/html

# storage/ is a volume: make sure the folders are there and writable
mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ "${NEXORA_ROLE:-app}" = "app" ]; then
    # Wait for the database (Coolify may start MySQL at the same time)
    tries=0
    until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Throwable $e) { exit(1); }'; do
        tries=$((tries + 1))
        if [ "$tries" -ge 30 ]; then echo "Database not reachable: check DB_HOST / DB_PASSWORD"; break; fi
        echo "Waiting for the database ($tries)..."
        sleep 2
    done

    php artisan migrate --force
    php artisan optimize
else
    php artisan optimize
fi

exec "$@"
