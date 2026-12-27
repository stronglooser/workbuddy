<?php

// Deutsche Meldungen für die Regeln, die workbuddy verwendet.
return [
    'after_or_equal' => ':attribute darf nicht vor :date liegen.',
    'array' => ':attribute muss eine Liste sein.',
    'confirmed' => 'Die Wiederholung von :attribute stimmt nicht überein.',
    'current_password' => 'Das Passwort stimmt nicht.',
    'date_format' => ':attribute hat nicht das erwartete Format.',
    'email' => ':attribute muss eine gültige E-Mail-Adresse sein.',
    'exists' => ':attribute ist ungültig.',
    'in' => ':attribute ist ungültig.',
    'max' => [
        'array' => ':attribute darf höchstens :max Einträge haben.',
        'numeric' => ':attribute darf höchstens :max sein.',
        'string' => ':attribute darf höchstens :max Zeichen lang sein.',
    ],
    'min' => [
        'array' => ':attribute braucht mindestens :min Einträge.',
        'numeric' => ':attribute muss mindestens :min sein.',
        'string' => ':attribute muss mindestens :min Zeichen lang sein.',
    ],
    'numeric' => ':attribute muss eine Zahl sein.',
    'required' => ':attribute fehlt.',
    'string' => ':attribute muss Text sein.',
    'unique' => ':attribute ist bereits vergeben.',

    'attributes' => [
        'email' => 'E-Mail-Adresse',
        'password' => 'Passwort',
        'starts_on' => 'Von',
        'ends_on' => 'Bis',
        'validFrom' => 'Gültig ab',
    ],
];
