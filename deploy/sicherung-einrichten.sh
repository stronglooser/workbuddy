#!/usr/bin/env bash
# Richtet die tägliche Sicherung der Datenbank ein. Einmalig als root ausführen:
#   sudo bash /var/www/workbuddy/app/deploy/sicherung-einrichten.sh
# Legt nur zwei eigene systemd-Dateien an und fasst sonst nichts an.
set -euo pipefail

NAME=workbuddy
HOME_DIR=/var/www/$NAME
APP_DIR=$HOME_DIR/app

[ "$(id -u)" = 0 ] || { echo "Bitte mit sudo ausführen."; exit 1; }
[ -x "$APP_DIR/deploy/sichern.sh" ] || { echo "$APP_DIR/deploy/sichern.sh fehlt. Ist der neueste Stand schon abgeholt?"; exit 1; }

cat > /etc/systemd/system/$NAME-sichern.service <<UNIT
[Unit]
Description=workbuddy: Datenbank sichern

[Service]
Type=oneshot
User=$NAME
Group=$NAME
Environment=HOME=$HOME_DIR
WorkingDirectory=$APP_DIR
ExecStart=$APP_DIR/deploy/sichern.sh
UNIT
cat > /etc/systemd/system/$NAME-sichern.timer <<UNIT
[Unit]
Description=workbuddy: Datenbank jede Nacht sichern

[Timer]
OnCalendar=*-*-* 03:20:00
Persistent=true

[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now $NAME-sichern.timer

echo "Erste Sicherung läuft …"
systemctl start $NAME-sichern.service
ls -lh "$HOME_DIR/sicherung" | tail -n 3
echo "Fertig. Die Sicherung läuft ab jetzt jede Nacht um 03:20 Uhr."
