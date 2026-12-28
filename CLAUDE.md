# workbuddy

Persönliche Dienstzeit-App (Laravel 13, Livewire 4, Tailwind 4). Oberfläche und Dokumentation sind deutsch, Bezeichner im Code englisch.

- Tests: `php artisan test`. Stil: `./vendor/bin/pint`. Oberfläche bauen: `npm run build`.
- Jede Tabelle hängt an `user_id`. Datensätze immer über die Beziehungen des angemeldeten Benutzers laden (`$user->shifts()->findOrFail($id)`), nie über das Modell direkt.
- Regelwerte nie fest im Code: Vorbelegung in `config/workbuddy.php`, alles Weitere in der Datenbank.
- Der Kalender entsteht in `App\Schedule\Schedule` aus Rotationsregel, gespeicherten Diensten und Abwesenheiten. Regeldienste haben keinen Datensatz, bis ein Tag geändert wird.
- Regelwerte liest man über `App\Regulations\Rulebook`, das Jahreskonto rechnet `App\Account\YearAccount`. Rotationsregeln haben eine Aufgabe: `dienste` (mögliche Dienste im Kalender, `Schedule::ruleShiftOn`) oder `plan` (fiktiver Jahresplan plus `plan_exceptions`, `Schedule::planShiftOn`, Grundlage für Urlaub und Krankheit). Ohne eigene Plan-Regel ist die Dienste-Regel zugleich der Jahresplan.
- Die Hochrechnung zum Jahresende (Livemonitor auf /konto) rechnet `App\Account\Forecast` (`YearAccount::forecast()`): gebucht, geplant und für Monate ohne Dienstplan geschätzt, mit dem eigenen Schnitt der letzten Monate oder ohne genug Daten mit dem Wert aus den Regeln. Fenster und Mindestzahl der Monate stehen in `config/workbuddy.php` unter `forecast`.
- Zeitnachweise (PDF der Zeitwirtschaft) liest `App\Timesheet\Reader`, `Check` prüft sie gegen Kalender und Jahreskonto, `Adoption` übernimmt daraus Einträge. Bezeichnungen und Kürzel des Nachweises stehen in `config/workbuddy.php` unter `timesheet`. Die PDF liegt auf der Platte `local` (nicht öffentlich); gespeichert werden nur Tabellenwerte, nie Angaben zur Person. Tests bauen ihre PDF mit `Tests\Support\TimesheetPdf`.
- Einsätze und Nachbesprechungen aus den Nachweisen liegen als `missions` vor (`App\Timesheet\MissionLog` gleicht sie bei jedem Speichern eines Nachweises ab, `MissionTimes` macht aus Uhrzeiten Zeitpunkte und erkennt ein verspätetes Dienstende). Fahrzeug, Funktion und Notiz trägt der Benutzer ein; der Abgleich fasst sie nie an. Der Rückblick (`App\Review\MissionYear`, /rueckblick) wertet sie aus.
- Die Einteilung im Dienst (Wache, Fahrzeug, Funktion, Besonderheiten, Übungen auch unter PA) steht als Text am Dienst (`shifts.station`, `vehicle`, `role`, `remarks`, `exercises`), eingetragen im Kalender. Die Auswahllisten sind `duty_options` (/einstellungen/listen, Vorbelegung `defaults.duty_options`). Einsätze ohne eigenen Eintrag lesen Fahrzeug und Funktion vom Dienst ihres Tages (`MissionYear::value`), kopiert wird nichts. `App\Review\DutyYear` zählt die Häufigkeiten.
- Familie und Freunde bekommen über `users.family_token` zwei Dinge ohne Anmeldung: das Abo (`IcsFeed`) und die Übersicht /familie/{token} (`App\Schedule\SharedSchedule`, nächste Dienste und Monatskalender mit möglichen Diensten). Mit `family_planned_only` fehlen ungeplante Abwesenheiten (`feed_unplanned_absences`), der Dienst des Tages bleibt stehen. Die Übersicht zeigt nie Notizen oder Einteilung.
- Zeiten sind Ortszeit ohne Umrechnung (`App\Schedule\WallClock`). Datumsspalten mit `whereDate` abfragen, damit SQLite und MariaDB gleich rechnen.
- Anwesenheit (`duration`) und angerechnete Arbeitszeit (`credited`) getrennt führen.
- Farben nur über die Variablen der Uniform-Designs in `resources/css/app.css`.
- Keine echten Dienst- oder Personaldaten ins Repository.
- Die Adresse der App steht nur in `APP_URL`.
