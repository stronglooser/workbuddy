# workbuddy

Dienste, Ruhezeiten und Überstunden im Blick. Eine persönliche Dienstzeit-App für den Einsatzdienst bei der Feuerwehr, gebaut als installierbare Web-App (PWA).

## Stand: Ausbaustufe 2

- Anmeldung mit E-Mail und Passwort, Konten nur per Befehl, keine Selbstregistrierung
- Dienstarten mit Beginn, Dauer und getrennt geführter angerechneter Arbeitszeit
- Rotationsregel mit Muster, erstem Tag und Gültig-ab-Datum. Vorgabe: Rhythmustage sind mögliche Dienste und werden im Kalender bestätigt; wahlweise gilt jeder Rhythmustag als Dienst
- Monatskalender, Startseite mit nächstem Dienst und Wochenübersicht
- Abwesenheiten: Urlaub, BU-Tag, Krank, Lehrgang (auch mit Übernachtung), Sperrtag, Freischicht
- Stundenkonto: Jahressoll, Gebuchtes und Geplantes, Ampel, Prognose der Saldierung zum Jahresende, Zähler für Urlaub, BU-Tage und Sperrtage, Hinweise bei Regelverstößen
- Feiertage nach Bundesland mit Gutschrift, im Kalender markiert
- Jahresplan: Muster der Rotationsregel plus einzelne Ausnahmetage; Urlaub und Krankheit zählen die Schichten dieses Plans
- Betriebsvereinbarung: die geltenden Regelungen der Dienststelle in einfachen Worten, mit den eigenen Regelwerten
- Eigenes Kalender-Abo (ICS) mit geheimem Link
- Übersicht für Familie und Freunde ohne Anmeldung: nächste Dienste und Kalender zum Blättern
- Uniform-Designs Blau, Sand und Rot, jeweils hell und dunkel

Noch nicht enthalten: Überstunden- und Gleitzeitkonto über mehrere Jahre, Rückblick, Nachweisprüfung, Erfassen ohne Netz, zweiter Faktor bei der Anmeldung, Übernahme aus Supershift.

## Technik

Laravel 13, Livewire 4, Tailwind 4, PHP ab 8.3. Lokal SQLite, auf dem Server MariaDB.

Alle Zeiten sind Ortszeit (`APP_TIMEZONE`, Vorgabe Europe/Berlin). Ein Dienst geht nach der Uhr an der Wand, also auch bei Zeitumstellung von 07:30 bis 07:30.

## Lokal starten

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed   # legt das erfundene Konto demo@example.com / beispiel-passwort-1 an
npm install
npm run build                # oder: npm run dev
php artisan serve
```

Eigenes Konto anlegen:

```sh
php artisan workbuddy:benutzer
```

## Tests

```sh
php artisan test
```

## Annahmen und Daten

Die Vorbelegung neuer Konten und die Regelwerte der Dienststelle stehen in `config/workbuddy.php` und sind in der App änderbar (Mehr, Regelwerte). Die Texte der Seite „Betriebsvereinbarung" sind eine Zusammenfassung in eigenen Worten; Originaldokumente gehören nicht ins Repository. Ins Repository gehören keine echten Dienst- oder Personaldaten; Tests und Beispielkonto verwenden erfundene Werte.

## Server

Siehe [docs/deployment.md](docs/deployment.md).
