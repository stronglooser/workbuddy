#!/usr/bin/env bash
# Holt neue Stände von main bei GitHub ab und baut sie. Läuft jede Minute
# über den systemd-Timer workbuddy-abholen, als Benutzer "workbuddy".
#
# Gebaut wird, solange der ausgecheckte Stand nicht als fertig gebaut
# vermerkt ist (storage/framework/installed). Ein fehlgeschlagener Bau wird
# deshalb wiederholt, frühestens nach zehn Minuten.
# ------------------------------------------------------------------------------------------------
# Alles steht in einer Funktion: Bash liest Skripte stückweise, und dieses
# Skript ersetzt sich beim Abholen selbst. So ist es vollständig gelesen,
# bevor es etwas ändert.
set -euo pipefail

main() {
    cd "$(dirname "$0")/.."

    exec 9>/tmp/workbuddy-abholen.lock
    flock -n 9 || exit 0

    git fetch --quiet origin main

    if [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ]; then
        echo "Neuer Stand: $(git rev-parse --short origin/main)"
        git merge --ff-only origin/main
        rm -f storage/framework/update-failed
        # Mit der neuen Fassung dieses Skripts weitermachen.
        exec "$0" "$@"
    fi

    local head built
    head=$(git rev-parse HEAD)
    built=$(cat storage/framework/installed 2>/dev/null || true)

    if [ "$built" = "$head" ]; then
        exit 0
    fi

    if [ -n "$(find storage/framework/update-failed -mmin -10 2>/dev/null)" ]; then
        exit 0
    fi

    echo "Baue Stand $(git rev-parse --short HEAD)"

    if ./deploy/update.sh; then
        rm -f storage/framework/update-failed
    else
        touch storage/framework/update-failed
        echo "Bau fehlgeschlagen, nächster Versuch in zehn Minuten."
        exit 1
    fi
}

main "$@"
exit
