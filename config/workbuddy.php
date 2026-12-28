<?php

return [

    /*
    | Zeitraum des Kalender-Abos (ICS), in Monaten vor und nach heute.
    */
    'feed_months_back' => (int) env('WORKBUDDY_FEED_MONTHS_BACK', 12),
    'feed_months_ahead' => (int) env('WORKBUDDY_FEED_MONTHS_AHEAD', 18),

    /*
    | Abwesenheiten, die nicht geplant sind. Der Link für Familie und Freunde
    | lässt sie weg, wenn er nur den geplanten Stand zeigt; der Dienst des
    | Tages bleibt dann stehen.
    */
    'feed_unplanned_absences' => ['krank'],

    /*
    | Übersicht für Familie und Freunde (/familie/…): so viele nächste Dienste
    | stehen oben, und so viele Monate vor und nach heute lässt sich blättern.
    */
    'family' => [
        'upcoming' => 5,
        'months_back' => 1,
        'months_ahead' => 12,
    ],

    /*
    | Hochrechnung des Jahreskontos: Der eigene Schnitt entsteht aus so vielen
    | abgeschlossenen Monaten vor heute. Liegen weniger Monate mit Diensten vor
    | als min_months, rechnet die App mit dem Wert aus den Regeln.
    */
    'forecast' => [
        'window_months' => 12,
        'min_months' => 3,
    ],

    /*
    | Vorbelegung für neue Benutzer. Alles davon lässt sich in der App ändern.
    | Die Werte sind Annahmen, bis die Regeln der Dienststelle bestätigt sind.
    */
    'defaults' => [
        'shift_types' => [
            // duration_minutes: Anwesenheit, credited_minutes: angerechnete Arbeitszeit.
            // Die Regeln nennen nur den Verfüger (06:30 bis 08:30). Dienstwechsel 07:30 und Tagesdienst 07:30 bis 16:15 mit 8 h entsprechen den Zeitnachweisen.
            ['key' => '24h', 'name' => '24 h Dienst', 'short' => '24', 'starts_at' => '07:30', 'duration_minutes' => 1440, 'credited_minutes' => 960],
            ['key' => 'tag', 'name' => 'Tagesdienst', 'short' => 'T', 'starts_at' => '07:30', 'duration_minutes' => 525, 'credited_minutes' => 480],
            // Dienstreise zählt wie ein Tagesdienst. Ohne Fahrt zur Arbeit, solange nicht anders eingestellt: Der Weg führt meist nicht zur Wache.
            ['key' => 'dienstreise', 'name' => 'Dienstreise', 'short' => 'DR', 'starts_at' => '07:30', 'duration_minutes' => 525, 'credited_minutes' => 480, 'commute' => false],
            // Geteilter Dienst: angerechnet wird die bewertete Zeit nach Rahmendienstplan, je Dienst einzutragen.
            ['key' => 'split', 'name' => 'Splitdienst', 'short' => 'S', 'starts_at' => '07:30', 'duration_minutes' => 720, 'credited_minutes' => 720],
            ['key' => 'zusatz', 'name' => 'Zusatzdienst', 'short' => 'Z', 'starts_at' => '07:30', 'duration_minutes' => 1440, 'credited_minutes' => 960],
            ['key' => 'tausch', 'name' => 'Tauschdienst', 'short' => 'TD', 'starts_at' => '07:30', 'duration_minutes' => 1440, 'credited_minutes' => 960],
            // Verfüger: Bereitschaft am Morgen. Ohne Abruf 2 h, mit Abruf der Dienst plus 1 h.
            // commute false: kein Weg zur Arbeitsstätte, zählt nicht bei den Arbeitsfahrten.
            ['key' => 'verfueger_frei', 'name' => 'Verfüger, nicht gebraucht', 'short' => 'V', 'starts_at' => '06:30', 'duration_minutes' => 120, 'credited_minutes' => 120, 'commute' => false],
            ['key' => 'verfueger', 'name' => 'Verfüger, Dienst angetreten', 'short' => 'VD', 'starts_at' => '07:30', 'duration_minutes' => 1440, 'credited_minutes' => 1020],
            // Freiwilligendienst: Dienst plus 2 h, gebucht auf das Freiwilligendienst-Konto.
            ['key' => 'freiwillig', 'name' => 'Freiwilligendienst', 'short' => 'F', 'starts_at' => '07:30', 'duration_minutes' => 1440, 'credited_minutes' => 1080, 'account' => 'freiwillig'],
            // Einsatz aus der Rufbereitschaft im Winterdienst: läuft über Überstunden, nicht über das Jahreskonto. Mit Fahrt zur Arbeit.
            // Nebendienst (`side`): im Kalender abgesetzt, zählt nicht als Dienst.
            // Archiviert: entsteht nur beim Übernehmen aus Zeitnachweisen, steht nicht in der Auswahl für neue Dienste.
            ['key' => 'winterdienst', 'name' => 'Winterdienst', 'short' => 'WD', 'starts_at' => '05:00', 'duration_minutes' => 480, 'credited_minutes' => 0, 'side' => true, 'archived' => true],
            // Rufbereitschaft von zu Hause: keine Stunden, keine Fahrt. Ebenfalls nur aus Zeitnachweisen.
            ['key' => 'rufbereitschaft', 'name' => 'Rufbereitschaft', 'short' => 'RB', 'starts_at' => '04:00', 'duration_minutes' => 840, 'credited_minutes' => 0, 'commute' => false, 'side' => true, 'archived' => true],
        ],
        // Langfristiger Dienstplan: Dienst, Ruhe, Dienst, Ruhe, Ruhe, Ruhe. Einträge sind Schlüssel aus shift_types oder null für frei.
        'rotation_pattern' => ['24h', null, '24h', null, null, null],
        // true: Der Rhythmus nennt nur mögliche Diensttage; echte Dienste werden im Kalender bestätigt.
        'rotation_confirm' => true,

        /*
        | Regelwerte der Dienststelle. Jeder Wert lässt sich je Benutzer unter
        | „Regelwerte" überschreiben; gespeichert wird nur die Abweichung.
        */
        'rules' => [
            // Jahresarbeitszeit: Anwesenheit und geschuldete Arbeitszeit in Stunden, Schichten im Jahr.
            'annual_presence_hours' => 2880,
            'annual_target_hours' => 1920,
            'shifts_per_year' => 120,
            'part_time_percent' => 100,
            // Wert einer 24-Stunden-Schicht und eines Tagesdienstes auf dem Jahreskonto, in Stunden.
            'shift_credit_hours' => 16,
            'day_duty_hours' => 8,
            // Urlaub in Schichten, kleinster Block in Schichten.
            'vacation_shifts' => 14,
            'vacation_block_min_shifts' => 3,
            // Ein Urlaubsblock im Jahr muss mindestens so viele Kalendertage lang sein.
            'vacation_long_block_days' => 14,
            // Blockierungstage (BU) im Jahr und höchstens am Stück.
            'bu_days' => 18,
            'bu_days_in_row' => 3,
            'lock_days' => 3,
            // Freiwünsche je Monat in Schichten; Freiwunsch 2 ist ein Durchschnitt und hängt von der Ampel ab.
            'free_wish_1_shifts' => 2,
            'free_wish_2_shifts' => 3,
            // Abgabe der Freiwünsche: zum Ersten, so viele Monate vor dem Planungsmonat.
            'wish_months_ahead' => 1,
            // Schichten je Kalendermonat: mindestens, höchstens, höchstens mit Zustimmung des Betriebsrats.
            'month_min_shifts' => 8,
            'month_max_shifts' => 11,
            'month_max_shifts_council' => 12,
            // Feiertage: Gutschrift für alle. Ein Dienst am Feiertag zählt daneben normal, ohne weiteren Zuschlag.
            'holiday_credit_hours' => 16,
            'holiday_worked_extra_hours' => 0,
            // Letzter Wochentag, an dem ein gesetzlicher Feiertag zählt (5 = Freitag, 6 = Samstag, 7 = Sonntag, also jeder Tag).
            'holiday_last_weekday' => 7,
            // Bundesland für die gesetzlichen Feiertage (Kürzel wie NW), null: nur bundesweite Feiertage.
            'state' => env('WORKBUDDY_STATE', 'NW'),
            'flex_minutes' => 15,
            // Ampelmodell: Reicht dieser Schnitt je verbleibendem Monat bis zum Jahressoll? Bis grün, bis gelb, darüber rot.
            'ampel_green_hours' => 160,
            'ampel_yellow_hours' => 168,
            // Jahresende: Anteil eines Plus, der ins Überstundenkonto geht, und Schichten, die ins Folgejahr dürfen.
            'overtime_transfer_percent' => 95,
            'carry_over_shifts' => 3,
        ],

        /*
        | Auswahllisten für die Einteilung am Dienst: Wache, Fahrzeug, Funktion, Übungsart.
        | Übliche Begriffe als Start; jeder Benutzer pflegt seine Listen unter „Listen".
        */
        'duty_options' => [
            'station' => ['Wache 1', 'Wache 2'],
            'vehicle' => ['ELW', 'HLF', 'TLF', 'DLK', 'RW', 'GW', 'RTW'],
            'role' => ['Zugführer', 'Gruppenführer', 'Maschinist', 'Angriffstrupp', 'Wassertrupp', 'Schlauchtrupp', 'Melder', 'Leitstelle'],
            'exercise' => ['Einsatzübung', 'Atemschutzübung', 'Atemschutzstrecke', 'Objektbegehung', 'Fahrzeug- und Gerätekunde', 'Unterricht', 'Dienstsport'],
        ],

        // Tage, die wie ein Feiertag gutgeschrieben werden, ohne gesetzlicher Feiertag zu sein.
        'special_days' => ['rosenmontag', 'heiligabend', 'silvester'],
    ],

    /*
    | Import aus der Jahresübersicht von Supershift (.pdf) oder einer Kalenderdatei (.ics).
    */
    'import' => [
        'max_kilobytes' => 2048,
        'max_events' => 3000,
        // Wörter im Titel eines Termins, bei denen eine Abwesenheit vorgeschlagen wird.
        'absence_keywords' => [
            'urlaub' => ['Urlaub'],
            'bu' => ['BU', 'BU-Tag', 'Blockierungstag'],
            'krank' => ['Krank', 'Krankheit'],
            'fortbildung' => ['Fortbildung', 'Lehrgang', 'Seminar', 'Schulung'],
            'sperrtag' => ['Sperrtag'],
            'freischicht' => ['Freischicht'],
        ],
    ],

    /*
    | Zeitnachweise der Zeitwirtschaft (PDF): lesen, prüfen, als Quelle übernehmen.
    | Bezeichnungen und Kürzel sind die der Dienststelle und lassen sich hier anpassen.
    */
    'timesheet' => [
        'max_kilobytes' => 4096,
        'max_files' => 12,
        // Wörter der Spalte „Beschreibung" => Art des Tages. Die Reihenfolge zählt: Der erste Treffer gilt.
        'kinds' => [
            'bu' => ['Ruhe an Urlaub'],
            'vacation' => ['Urlaub'],
            'sick' => ['Krank'],
            'wish1' => ['Freiwunsch 1'],
            'wish2' => ['Freiwunsch 2'],
            'standby' => ['Vfü pass'],
            'trip' => ['Dienstreise'],
            'work' => ['anwesend'],
            'rest' => ['Ruhetag'],
            // Rufbereitschaft: kein Dienst und keine Abwesenheit, Einsätze daraus stehen in den Unterzeilen.
            'oncall' => ['Rufb.'],
        ],
        // Unterzeilen mit Uhrzeit, die ein eigener Einsatz außerhalb des Dienstplans sind: Wort => Schlüssel der Dienstart.
        'deployments' => ['WD Agent Fläche' => 'winterdienst'],
        // Dienstart für einen Tag in Rufbereitschaft ohne Einsatz.
        'oncall_type' => 'rufbereitschaft',
        // Unterzeilen mit Uhrzeit, die beim Übernehmen als Notiz am Dienst stehen: Wort => Bezeichnung.
        'activities' => ['SACHGEBIET' => 'Sachgebiet', 'NACHBESPR' => 'Nachbesprechung'],
        // Unterzeilen mit Uhrzeit, die im Rückblick als Nachbesprechung neben den Einsätzen (Zeile EINSATZ) zählen.
        'debriefs' => ['NACHBESPR'],
        // Stempelt jemand höchstens so viele Minuten nach dem Dienstwechsel aus, gilt das als verspätetes Dienstende.
        'late_end_max_minutes' => 360,
        // Kürzel, bei denen ein Tagesdienst geplant war, und die Pause, die von der Anwesenheit abgeht.
        'day_duty_plans' => ['WTAG'],
        'day_duty_break_minutes' => 45,
        // Kürzel der Spalte „TAZP" => Schlüssel der Dienstart, die beim Übernehmen angelegt wird.
        // Art des Tages => Dienstart, unabhängig vom Kürzel.
        'kind_types' => ['trip' => 'dienstreise'],
        'plan_types' => ['W24' => '24h', 'WS24' => 'split', 'WTAG' => 'tag', 'WVPA' => 'verfueger_frei'],
        // Steht an einem solchen Tag „anwesend“, wurde der Dienst angetreten: Dienstart laut Kürzel => Dienstart des angetretenen Dienstes.
        'called_types' => ['verfueger_frei' => 'verfueger'],
        // Kürzel, bei denen ein ganzer 24-Stunden-Dienst geplant war: Dafür gelten Schichtwert und Gleitzeitregel.
        'full_shift_plans' => ['W24'],
        // Anwesenheit vor dieser Uhrzeit zählt beim 24-Stunden-Dienst nicht mit.
        'flex_window_start' => '07:00',
        // Bezeichnungen der Zeitkonten in der Monatsübersicht.
        'accounts' => [
            'year' => 'Jahresarbeitszeitkonto',
            'shifts' => 'Schichten Über-/Unterdeckung',
            'flex' => 'Gleitzeit',
            'vacation' => 'Urlaubsschicht (Rest)',
        ],
    ],

    /*
    | Rückblick: Auswertung der Einsätze.
    */
    'review' => [
        // Ein Einsatz zählt als Nachteinsatz, wenn er in diesem Fenster beginnt.
        'night' => ['22:00', '06:00'],
    ],

    'themes' => ['blau', 'sand', 'rot'],
    'appearances' => ['system', 'hell', 'dunkel'],
];
