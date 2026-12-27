# workbuddy auf dem Hetzner-Server

workbuddy läuft auf dem gemeinsamen Server neben firenet und der Herzigen Kramerei und ist so abgeschottet wie die Kramerei:

| | |
|---|---|
| Adresse | `https://workbuddy.firenet-app.de` (steht nur in `APP_URL`) |
| Ordner | `/var/www/workbuddy`, die App liegt in `/var/www/workbuddy/app` |
| Systembenutzer | `workbuddy`, ohne Login |
| PHP | eigener FPM-Pool `workbuddy` mit `/run/php/workbuddy.sock`, auf den eigenen Ordner beschränkt |
| Datenbank | MariaDB, Datenbank und Benutzer `workbuddy` |
| nginx | eigener Host `workbuddy` mit exaktem Namen; hat Vorrang vor `firenet-mandanten` (`*.firenet-app.de`) |
| Zertifikat | das vorhandene für `*.firenet-app.de` |
| Auslieferung | Timer `workbuddy-abholen` holt jede Minute den Stand von `main` und baut ihn |

DNS braucht keinen Eintrag: `*.firenet-app.de` zeigt bereits auf den Server.

## Einrichten

Das Skript `deploy/server-einrichten.sh` erledigt alles in einem Lauf. Es legt nur Neues an, überschreibt nichts Vorhandenes und lädt nginx und PHP-FPM erst nach bestandener Prüfung neu. firenet und die Kramerei bleiben unberührt.

```sh
sudo bash server-einrichten.sh
```

Beim ersten Lauf hält es an und zeigt einen Schlüssel. Den bei GitHub als Deploy-Key eintragen (nur lesen): <https://github.com/stronglooser/workbuddy/settings/keys/new>. Danach das Skript noch einmal starten.

Zum Schluss das eigene Konto anlegen:

```sh
sudo -u workbuddy -H bash -c 'cd /var/www/workbuddy/app && php artisan workbuddy:benutzer'
```

## Danach in firenet

firenet vergibt Subdomains an Einheiten. Den Namen `workbuddy` dort als Einheitsname sperren, damit ihn niemand belegen kann.

## Betrieb

- Neue Stände: Alles, was auf `main` landet, ist innerhalb von ein bis zwei Minuten live. Protokoll: `journalctl -u workbuddy-abholen -n 50`.
- Schlägt ein Bau fehl, versucht der Timer es alle zehn Minuten erneut, bis der Stand gebaut ist.
- Von Hand bauen: `sudo -u workbuddy -H bash -c 'cd /var/www/workbuddy/app && ./deploy/abholen.sh'`
- Abholen anhalten: `sudo systemctl stop workbuddy-abholen.timer`
- Fehlerprotokoll der App: `/var/www/workbuddy/app/storage/logs/laravel.log`

## Sicherung

Dienstzeiten über Jahre sind nicht wiederbeschaffbar. `deploy/sichern.sh` legt jede Nacht um 03:20 Uhr einen gepackten Abzug der Datenbank in `/var/www/workbuddy/sicherung` ab und behält 30 Tage. Daneben entsteht ein Archiv der abgelegten Zeitnachweise (`storage/app/private/timesheets`, Dateiname endet auf `-dateien.tar.gz`), sobald welche hochgeladen sind.

- Einmalig einrichten: `sudo bash /var/www/workbuddy/app/deploy/sicherung-einrichten.sh`
- Protokoll: `journalctl -u workbuddy-sichern -n 20`
- Zurückspielen: `gunzip -c /var/www/workbuddy/sicherung/workbuddy-JJJJ-MM-TT-hhmm.sql.gz | sudo mariadb workbuddy`
- Zeitnachweise zurückspielen, im App-Ordner als Benutzer der App: `tar -xzf ../sicherung/workbuddy-JJJJ-MM-TT-hhmm-dateien.tar.gz`

Die Sicherung liegt auf demselben Server. Sie hilft bei einem Fehler in den Daten, nicht bei einem Ausfall des Servers. Eine verschlüsselte Kopie außerhalb des Servers fehlt noch, ebenso eine Probe der Wiederherstellung.

## Wieder entfernen

```sh
sudo systemctl disable --now workbuddy-abholen.timer
sudo rm /etc/systemd/system/workbuddy-abholen.{service,timer}
sudo systemctl disable --now workbuddy-sichern.timer
sudo rm /etc/systemd/system/workbuddy-sichern.{service,timer}
sudo rm /etc/nginx/sites-enabled/workbuddy /etc/nginx/sites-available/workbuddy && sudo nginx -t && sudo systemctl reload nginx
sudo rm /etc/php/8.5/fpm/pool.d/workbuddy.conf && sudo systemctl reload php8.5-fpm
```

Ordner, Benutzer und Datenbank bleiben dabei erhalten.

## Später: eigene Domain

1. Neue Domain auf den Server zeigen lassen, Zertifikat mit certbot holen, in der nginx-Datei `server_name` und die Zertifikatspfade ergänzen.
2. `APP_URL` in `/var/www/workbuddy/app/.env` ändern, danach `sudo -u workbuddy php artisan optimize`.
3. Die alte Adresse dauerhaft auf die neue weiterleiten.
4. Kalender-Abos neu abonnieren und die App neu zum Home-Bildschirm hinzufügen, beides hängt an der Adresse.
