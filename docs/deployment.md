# workbuddy auf dem Hetzner-Server

workbuddy läuft auf dem gemeinsamen Server in einem eigenen Ordner, mit eigenem Systembenutzer, eigenem PHP-FPM-Pool und eigener Datenbank. firenet und die Kramerei werden dabei nicht angefasst.

Diese Anleitung ist am Server noch nicht erprobt. Pfade und PHP-Version bitte mit dem vergleichen, was dort für firenet eingerichtet ist. Voraussetzung ist PHP 8.3 oder neuer mit den üblichen Laravel-Erweiterungen und `pdo_mysql`.

## 1. DNS

Zeigt `*.firenet-app.de` bereits auf den Server, ist nichts zu tun. Sonst einen A-Eintrag (und AAAA, falls IPv6 genutzt wird) für `workbuddy.firenet-app.de` auf die Server-Adresse anlegen.

## 2. Name in firenet sperren

firenet vergibt Subdomains an Einheiten. Den Namen `workbuddy` dort als Einheitsname sperren, damit ihn niemand belegen kann.

## 3. Benutzer und Ordner

```sh
sudo adduser --system --group --home /var/www/workbuddy workbuddy
sudo -u workbuddy git clone git@github.com:stronglooser/workbuddy.git /var/www/workbuddy/current
```

Für den Zugriff auf das private Repository einen Deploy-Key (nur lesen) für den Benutzer `workbuddy` anlegen und bei GitHub unter Settings, Deploy keys eintragen.

## 4. Datenbank

```sql
CREATE DATABASE workbuddy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'workbuddy'@'localhost' IDENTIFIED BY '<langes Zufallspasswort>';
GRANT ALL PRIVILEGES ON workbuddy.* TO 'workbuddy'@'localhost';
```

## 5. Einstellungen

```sh
cd /var/www/workbuddy/current
sudo -u workbuddy cp .env.example .env
sudo -u workbuddy php artisan key:generate
```

In `.env` setzen:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://workbuddy.firenet-app.de
DB_CONNECTION=mariadb
DB_DATABASE=workbuddy
DB_USERNAME=workbuddy
DB_PASSWORD=<Passwort aus Schritt 4>
SESSION_SECURE_COOKIE=true
LOG_LEVEL=warning
```

`SESSION_DOMAIN` bleibt leer. So gilt die Anmeldung nur für die eigene Subdomain und nicht für firenet.

## 6. Installieren

```sh
cd /var/www/workbuddy/current
sudo -u workbuddy ./deploy/update.sh
sudo -u workbuddy php artisan workbuddy:benutzer
```

Der letzte Befehl legt dein Konto an und fragt nach E-Mail, Name, einem bekannten Diensttag und dem Passwort.

Node wird nur zum Bauen der Oberfläche gebraucht. Fehlt es auf dem Server, `npm run build` auf einem anderen Rechner ausführen und den Ordner `public/build` hochladen.

## 7. PHP-FPM und nginx

```sh
sudo cp deploy/php-fpm-workbuddy.conf /etc/php/8.3/fpm/pool.d/workbuddy.conf
sudo systemctl reload php8.3-fpm
sudo cp deploy/nginx-workbuddy.conf /etc/nginx/sites-available/workbuddy
sudo ln -s /etc/nginx/sites-available/workbuddy /etc/nginx/sites-enabled/workbuddy
```

Zertifikat: Deckt das vorhandene Zertifikat `*.firenet-app.de` ab, dessen Pfade in der nginx-Datei eintragen. Sonst ein eigenes holen:

```sh
sudo certbot certonly --nginx -d workbuddy.firenet-app.de
```

Dann prüfen und neu laden. `nginx -t` zeigt Fehler, bevor etwas live geht:

```sh
sudo nginx -t && sudo systemctl reload nginx
```

## 8. Aktualisieren

```sh
cd /var/www/workbuddy/current && sudo -u workbuddy ./deploy/update.sh
```

## 9. Sicherung

Dienstzeiten über Jahre sind nicht wiederbeschaffbar. Täglich `mysqldump workbuddy` verschlüsselt auf die Storage Box legen, so wie bei firenet, und die Wiederherstellung einmal ausprobieren.

## Später: eigene Domain

1. Neue Domain auf den Server zeigen lassen, Zertifikat holen, `server_name` ergänzen.
2. `APP_URL` in `.env` ändern, danach `php artisan config:cache`.
3. Die alte Adresse dauerhaft auf die neue weiterleiten.
4. Kalender-Abos neu abonnieren und die App neu zum Home-Bildschirm hinzufügen, beides hängt an der Adresse.
