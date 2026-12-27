# workbuddy

Persönliche Dienstzeit-App (Laravel 13, Livewire 4, Tailwind 4). Oberfläche und Dokumentation sind deutsch, Bezeichner im Code englisch.

- Tests: `php artisan test`. Stil: `./vendor/bin/pint`. Oberfläche bauen: `npm run build`.
- Jede Tabelle hängt an `user_id`. Datensätze immer über die Beziehungen des angemeldeten Benutzers laden (`$user->shifts()->findOrFail($id)`), nie über das Modell direkt.
- Regelwerte nie fest im Code: Vorbelegung in `config/workbuddy.php`, alles Weitere in der Datenbank.
- Der Kalender entsteht in `App\Schedule\Schedule` aus Rotationsregel, gespeicherten Diensten und Abwesenheiten. Regeldienste haben keinen Datensatz, bis ein Tag geändert wird.
- Regelwerte liest man über `App\Regulations\Rulebook`, das Jahreskonto rechnet `App\Account\YearAccount`. Der Jahresplan ist die Rotationsregel plus `plan_exceptions`.
- Zeiten sind Ortszeit ohne Umrechnung (`App\Schedule\WallClock`). Datumsspalten mit `whereDate` abfragen, damit SQLite und MariaDB gleich rechnen.
- Anwesenheit (`duration`) und angerechnete Arbeitszeit (`credited`) getrennt führen.
- Farben nur über die Variablen der Uniform-Designs in `resources/css/app.css`.
- Keine echten Dienst- oder Personaldaten ins Repository.
- Die Adresse der App steht nur in `APP_URL`.
