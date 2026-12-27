#!/usr/bin/env bash
# Holt neue Stände von main bei GitHub ab und baut sie. Läuft jede Minute
# über den systemd-Timer workbuddy-abholen, als Benutzer "workbuddy".
set -euo pipefail
cd "$(dirname "$0")/.."

exec 9>/tmp/workbuddy-abholen.lock
flock -n 9 || exit 0

git fetch --quiet origin main

if [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ]; then
    exit 0
fi

echo "Neuer Stand: $(git rev-parse --short origin/main)"
git merge --ff-only origin/main
./deploy/update.sh
