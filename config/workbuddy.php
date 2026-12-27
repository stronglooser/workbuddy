<?php

return [

    /*
    | Zeitraum des Kalender-Abos (ICS), in Monaten vor und nach heute.
    */
    'feed_months_back' => (int) env('WORKBUDDY_FEED_MONTHS_BACK', 12),
    'feed_months_ahead' => (int) env('WORKBUDDY_FEED_MONTHS_AHEAD', 18),

    /*
    | Vorbelegung für neue Benutzer. Alles davon lässt sich in der App ändern.
    | Die Werte sind Annahmen, bis die Regeln der Dienststelle bestätigt sind.
    */
    'defaults' => [
        'shift_types' => [
            // duration_minutes: Anwesenheit, credited_minutes: angerechnete Arbeitszeit.
            ['key' => '24h', 'name' => '24 h Dienst', 'short' => '24', 'starts_at' => '07:00', 'duration_minutes' => 1440, 'credited_minutes' => 960],
            ['key' => 'tag', 'name' => 'Tagesdienst', 'short' => 'T', 'starts_at' => '07:00', 'duration_minutes' => 480, 'credited_minutes' => 480],
            // Geteilter Dienst: angerechnet wird die Anwesenheit laut Stempeluhr, je Dienst einzutragen.
            ['key' => 'split', 'name' => 'Splitdienst', 'short' => 'S', 'starts_at' => '07:00', 'duration_minutes' => 720, 'credited_minutes' => 720],
            ['key' => 'zusatz', 'name' => 'Zusatzdienst', 'short' => 'Z', 'starts_at' => '07:00', 'duration_minutes' => 1440, 'credited_minutes' => 960],
            ['key' => 'tausch', 'name' => 'Tauschdienst', 'short' => 'TD', 'starts_at' => '07:00', 'duration_minutes' => 1440, 'credited_minutes' => 960],
        ],
        // Ein Tag Dienst, ein Tag frei. Einträge sind Schlüssel aus shift_types oder null für frei.
        'rotation_pattern' => ['24h', null],
        // true: Der Rhythmus nennt nur mögliche Diensttage; echte Dienste werden im Kalender bestätigt.
        'rotation_confirm' => true,
    ],

    'themes' => ['blau', 'sand', 'rot'],
    'appearances' => ['system', 'hell', 'dunkel'],
];
