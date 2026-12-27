#!/usr/bin/env bash
# Holt den aktuellen Stand und baut die App neu. Als Benutzer "workbuddy" im Projektordner ausführen.
set -euo pipefail
cd "$(dirname "$0")/.."

php artisan down --retry=15 || true
trap 'php artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction

if command -v npm >/dev/null 2>&1; then
    npm ci
    npm run build
fi

php artisan migrate --force
php artisan optimize
