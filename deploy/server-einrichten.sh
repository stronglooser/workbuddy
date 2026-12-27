#!/usr/bin/env bash
#
# Richtet workbuddy auf dem Server ein: eigener Benutzer, eigener Ordner,
# eigene Datenbank, eigener PHP-FPM-Pool, eigener nginx-Host und ein Timer,
# der neue Stände von GitHub abholt. Muster wie bei der Herzigen Kramerei.
#
# Aufruf als root:  sudo bash server-einrichten.sh
#
# Das Skript legt nur Neues an. Vorhandene Dateien von firenet und der
# Kramerei fasst es nicht an, und es bricht ab, statt etwas zu überschreiben.
# nginx und PHP-FPM werden erst nach bestandener Konfigurationsprüfung neu
# geladen (reload, kein Neustart). Es kann gefahrlos erneut gestartet werden.
set -euo pipefail

NAME=workbuddy
HOME_DIR=/var/www/workbuddy
APP_DIR=$HOME_DIR/app
HOST=workbuddy.firenet-app.de
REPO=git@github.com:stronglooser/workbuddy.git
PHP_VERSION=8.5
POOL_FILE=/etc/php/$PHP_VERSION/fpm/pool.d/$NAME.conf
NGINX_FILE=/etc/nginx/sites-available/$NAME
CERT_DIR=/etc/letsencrypt/live/firenet-app.de

say() { printf '\n== %s\n' "$*"; }
as_app() { sudo -u "$NAME" -H "$@"; }

[ "$(id -u)" -eq 0 ] || { echo "Bitte mit sudo starten."; exit 1; }
[ -d "/etc/php/$PHP_VERSION/fpm/pool.d" ] || { echo "PHP-FPM $PHP_VERSION nicht gefunden."; exit 1; }
[ -f "$CERT_DIR/fullchain.pem" ] || { echo "Zertifikat $CERT_DIR fehlt."; exit 1; }

say "1/8 Benutzer und Ordner"
if ! id "$NAME" >/dev/null 2>&1; then
    adduser --system --group --home "$HOME_DIR" --shell /usr/sbin/nologin "$NAME"
fi
mkdir -p "$HOME_DIR"
chown "$NAME:$NAME" "$HOME_DIR"
chmod 750 "$HOME_DIR"
# nginx (www-data) darf die Dateien lesen, mehr nicht.
usermod -aG "$NAME" www-data

say "2/8 Zugang zu GitHub"
if [ ! -f "$HOME_DIR/.ssh/id_ed25519" ]; then
    as_app mkdir -p "$HOME_DIR/.ssh"
    chmod 700 "$HOME_DIR/.ssh"
    as_app ssh-keygen -q -t ed25519 -N '' -C "workbuddy@$(hostname)" -f "$HOME_DIR/.ssh/id_ed25519"
fi
as_app sh -c "ssh-keyscan -t ed25519 github.com 2>/dev/null > $HOME_DIR/.ssh/known_hosts"

if [ ! -d "$APP_DIR/.git" ]; then
    if ! as_app git clone --quiet --branch main "$REPO" "$APP_DIR"; then
        echo
        echo "GitHub kennt den Schlüssel dieses Servers noch nicht."
        echo "Trage ihn als Deploy-Key ein (nur lesen, ohne Schreibrecht):"
        echo "  https://github.com/stronglooser/workbuddy/settings/keys/new"
        echo
        cat "$HOME_DIR/.ssh/id_ed25519.pub"
        echo
        echo "Danach dieses Skript noch einmal starten."
        exit 2
    fi
fi

say "3/8 Datenbank"
if [ ! -f "$APP_DIR/.env" ]; then
    DB_PASSWORD=$(openssl rand -hex 24)
    mariadb <<SQL
CREATE DATABASE IF NOT EXISTS \`$NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$NAME'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
ALTER USER '$NAME'@'localhost' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL PRIVILEGES ON \`$NAME\`.* TO '$NAME'@'localhost';
SQL

    say "4/8 Einstellungen"
    as_app cp "$APP_DIR/.env.example" "$APP_DIR/.env"
    chmod 600 "$APP_DIR/.env"
    set_env() { sed -i -E "s|^#? ?$1=.*|$1=$2|" "$APP_DIR/.env"; }
    set_env APP_ENV production
    set_env APP_DEBUG false
    set_env APP_URL "https://$HOST"
    set_env LOG_LEVEL warning
    set_env DB_CONNECTION mariadb
    set_env DB_HOST 127.0.0.1
    set_env DB_PORT 3306
    set_env DB_DATABASE "$NAME"
    set_env DB_USERNAME "$NAME"
    set_env DB_PASSWORD "$DB_PASSWORD"
    echo "SESSION_SECURE_COOKIE=true" >> "$APP_DIR/.env"
else
    echo "Einstellungen (.env) sind schon da, Datenbank und .env bleiben unverändert."
fi

# Auch nach einem abgebrochenen ersten Lauf: Pakete holen und den Schlüssel erzeugen, falls er fehlt.
(cd "$APP_DIR" && as_app composer install --no-dev --optimize-autoloader --no-interaction --quiet)
if ! grep -q '^APP_KEY=base64:' "$APP_DIR/.env"; then
    (cd "$APP_DIR" && as_app php artisan key:generate --force)
fi

say "5/8 App bauen"
# Gleiche Sperre wie der Timer, damit nie zwei Builds gleichzeitig laufen.
(cd "$APP_DIR" && as_app flock /tmp/workbuddy-abholen.lock ./deploy/update.sh)
chmod -R g+rX,o-rwx "$APP_DIR"
chmod 600 "$APP_DIR/.env"

say "6/8 PHP-FPM-Pool"
POOL_NEW=no
if [ ! -f "$POOL_FILE" ]; then
    cp "$APP_DIR/deploy/php-fpm-workbuddy.conf" "$POOL_FILE"
    POOL_NEW=yes
fi
if ! "php-fpm$PHP_VERSION" -t; then
    echo "PHP-FPM meldet einen Fehler."
    if [ "$POOL_NEW" = yes ]; then
        echo "Der neue Pool wird wieder entfernt, firenet und Kramerei laufen unverändert weiter."
        rm -f "$POOL_FILE"
    fi
    exit 1
fi
systemctl reload "php$PHP_VERSION-fpm"

say "7/8 nginx"
NGINX_NEW=no
if [ ! -f "$NGINX_FILE" ]; then
    cp "$APP_DIR/deploy/nginx-workbuddy.conf" "$NGINX_FILE"
    ln -s "$NGINX_FILE" "/etc/nginx/sites-enabled/$NAME"
    NGINX_NEW=yes
fi
if ! nginx -t; then
    echo "nginx meldet einen Fehler."
    if [ "$NGINX_NEW" = yes ]; then
        echo "Der neue Host wird wieder entfernt, firenet und Kramerei laufen unverändert weiter."
        rm -f "/etc/nginx/sites-enabled/$NAME" "$NGINX_FILE"
    fi
    exit 1
fi
systemctl reload nginx

say "8/8 Timer zum Abholen neuer Stände"
cat > /etc/systemd/system/$NAME-abholen.service <<UNIT
[Unit]
Description=workbuddy: neuen Stand von GitHub abholen
After=network-online.target

[Service]
Type=oneshot
User=$NAME
Group=$NAME
Environment=HOME=$HOME_DIR
WorkingDirectory=$APP_DIR
ExecStart=$APP_DIR/deploy/abholen.sh
UNIT
cat > /etc/systemd/system/$NAME-abholen.timer <<UNIT
[Unit]
Description=workbuddy: jede Minute nach neuen Ständen sehen

[Timer]
OnBootSec=2min
OnUnitActiveSec=1min

[Install]
WantedBy=timers.target
UNIT
systemctl daemon-reload
systemctl enable --now $NAME-abholen.timer

say "Fertig"
echo "Prüfen:        curl -sI https://$HOST/anmelden | head -1"
echo "Konto anlegen: sudo -u $NAME -H bash -c 'cd $APP_DIR && php artisan workbuddy:benutzer'"
