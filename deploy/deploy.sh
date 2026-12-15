#!/usr/bin/env bash
# Update the live site:  bash deploy/deploy.sh
# (run as the deploy user from /var/www/nexora-tutor-server)
set -euo pipefail
cd "$(dirname "$0")/.."

php artisan down --retry=30 || true
trap 'php artisan up' EXIT

git pull --ff-only
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build

php artisan migrate --force
php artisan optimize          # config, routes, views, events cached
php artisan storage:link 2>/dev/null || true

sudo systemctl reload php8.3-fpm
echo "Deployed $(git log -1 --format='%h %s')"
