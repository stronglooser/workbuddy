#!/usr/bin/env bash
# Baut den ausgecheckten Stand: Pakete, Oberfläche, Datenbank, Cache.
# Als Benutzer "workbuddy" ausführen. Holt selbst nichts von GitHub.
set -euo pipefail
cd "$(dirname "$0")/.."

export HOME="${HOME:-/var/www/workbuddy}"
export COMPOSER_HOME="$HOME/.composer"
export npm_config_cache="$HOME/.npm"

if [ -f storage/framework/installed ]; then
    php artisan down --retry=15 || true
    trap 'php artisan up' EXIT
fi

composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build
php artisan migrate --force
php artisan optimize
touch storage/framework/installed
