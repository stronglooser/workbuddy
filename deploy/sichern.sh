#!/usr/bin/env bash
# Tägliche Sicherung der Datenbank und der abgelegten Dateien (Zeitnachweise als PDF). Läuft als Benutzer der App (Timer workbuddy-sichern).
# Ablage: ../sicherung neben dem App-Ordner, gepackt, nur für den Benutzer lesbar.
# Ältere Sicherungen als KEEP_DAYS Tage werden gelöscht.
#
# Zurückspielen: gunzip -c sicherung/workbuddy-JJJJ-MM-TT-hhmm.sql.gz | mariadb workbuddy
# Dateien zurückspielen, im App-Ordner: tar -xzf ../sicherung/workbuddy-JJJJ-MM-TT-hhmm-dateien.tar.gz
set -euo pipefail

cd "$(dirname "$0")/.."
TARGET_DIR="${TARGET_DIR:-$(pwd)/../sicherung}"
KEEP_DAYS="${KEEP_DAYS:-30}"

env_value() {
    grep -E "^$1=" .env | tail -n 1 | cut -d= -f2- | sed -e 's/^"\(.*\)"$/\1/' -e "s/^'\(.*\)'\$/\1/"
}

umask 077
mkdir -p "$TARGET_DIR"

# Zugangsdaten über eine Datei übergeben, damit das Passwort nicht in der Prozessliste steht.
CREDENTIALS=$(mktemp)
PARTIAL=""
trap 'rm -f "$CREDENTIALS" "$PARTIAL"' EXIT
cat > "$CREDENTIALS" <<CNF
[client]
host=$(env_value DB_HOST)
port=$(env_value DB_PORT)
user=$(env_value DB_USERNAME)
password="$(env_value DB_PASSWORD)"
CNF

FILE="$TARGET_DIR/workbuddy-$(date +%F-%H%M).sql.gz"
PARTIAL="$FILE.teil"
mariadb-dump --defaults-extra-file="$CREDENTIALS" --single-transaction --no-tablespaces \
    "$(env_value DB_DATABASE)" | gzip > "$PARTIAL"
gzip -t "$PARTIAL"
mv "$PARTIAL" "$FILE"
PARTIAL=""

echo "Gesichert: $FILE ($(du -h "$FILE" | cut -f1))"

# Abgelegte Dateien: die Zeitnachweise. Ohne Dateien entsteht kein Archiv.
STORE="storage/app/private/timesheets"
if [ -d "$STORE" ] && [ -n "$(find "$STORE" -type f -print -quit)" ]; then
    FILES="${FILE%.sql.gz}-dateien.tar.gz"
    PARTIAL="$FILES.teil"
    tar -czf "$PARTIAL" "$STORE"
    gzip -t "$PARTIAL"
    mv "$PARTIAL" "$FILES"
    PARTIAL=""
    echo "Gesichert: $FILES ($(du -h "$FILES" | cut -f1))"
fi

find "$TARGET_DIR" \( -name 'workbuddy-*.sql.gz' -o -name 'workbuddy-*-dateien.tar.gz' \) -mtime "+$KEEP_DAYS" -delete
