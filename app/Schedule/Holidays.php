<?php

namespace App\Schedule;

use Carbon\CarbonImmutable;

/**
 * Gesetzliche Feiertage eines Jahres und die Tage, die der Betrieb wie einen
 * Feiertag gutschreibt (zum Beispiel Heiligabend).
 */
final class Holidays
{
    public const STATES = [
        'BW' => 'Baden-Württemberg', 'BY' => 'Bayern', 'BE' => 'Berlin', 'BB' => 'Brandenburg',
        'HB' => 'Bremen', 'HH' => 'Hamburg', 'HE' => 'Hessen', 'MV' => 'Mecklenburg-Vorpommern',
        'NI' => 'Niedersachsen', 'NW' => 'Nordrhein-Westfalen', 'RP' => 'Rheinland-Pfalz', 'SL' => 'Saarland',
        'SN' => 'Sachsen', 'ST' => 'Sachsen-Anhalt', 'SH' => 'Schleswig-Holstein', 'TH' => 'Thüringen',
    ];

    /** Feiertage, die nur in einzelnen Ländern gelten. Örtliche Feiertage einzelner Gemeinden fehlen. */
    private const BY_STATE = [
        'dreikoenige' => ['BW', 'BY', 'ST'],
        'frauentag' => ['BE', 'MV'],
        'ostersonntag' => ['BB'],
        'pfingstsonntag' => ['BB'],
        'fronleichnam' => ['BW', 'BY', 'HE', 'NW', 'RP', 'SL'],
        'mariaehimmelfahrt' => ['SL'],
        'weltkindertag' => ['TH'],
        'reformationstag' => ['BB', 'HB', 'HH', 'MV', 'NI', 'SN', 'ST', 'SH', 'TH'],
        'allerheiligen' => ['BW', 'BY', 'NW', 'RP', 'SL'],
        'busstag' => ['SN'],
    ];

    private const NATIONWIDE = [
        'neujahr', 'karfreitag', 'ostermontag', 'maifeiertag', 'himmelfahrt',
        'pfingstmontag', 'einheit', 'weihnachten1', 'weihnachten2',
    ];

    /**
     * @param  list<string>  $specialDays  Schlüssel der Tage, die wie ein Feiertag zählen
     * @param  int  $lastWeekday  letzter Wochentag (1 = Montag), an dem ein gesetzlicher Feiertag gutgeschrieben wird
     * @return array<string, Holiday> nach Datum sortiert, Schlüssel Y-m-d
     */
    public static function forYear(int $year, ?string $state, array $specialDays = [], int $lastWeekday = 7): array
    {
        $days = self::days($year);
        $holidays = [];

        foreach ($days as $key => [$date, $name]) {
            $legal = in_array($key, self::NATIONWIDE, true) || in_array($state, self::BY_STATE[$key] ?? [], true);
            $special = in_array($key, $specialDays, true);

            if (! $legal && ! $special) {
                continue;
            }

            // Ein gesetzlicher Feiertag zählt nur an den eingestellten Wochentagen, ein Vorfesttag immer.
            $credited = $legal ? $date->isoWeekday() <= $lastWeekday : true;
            $holidays[$date->format('Y-m-d')] = new Holiday($date, $name, $legal, $credited);
        }

        ksort($holidays);

        return $holidays;
    }

    /** @return array<string, array{CarbonImmutable, string}> */
    private static function days(int $year): array
    {
        $easter = self::easterSunday($year);
        $fixed = fn (int $month, int $day) => CarbonImmutable::create($year, $month, $day);
        // Buß- und Bettag: Mittwoch vor dem 23. November.
        $repentance = $fixed(11, 22);
        while ($repentance->isoWeekday() !== 3) {
            $repentance = $repentance->subDay();
        }

        return [
            'neujahr' => [$fixed(1, 1), 'Neujahr'],
            'dreikoenige' => [$fixed(1, 6), 'Heilige Drei Könige'],
            'rosenmontag' => [$easter->subDays(48), 'Rosenmontag'],
            'frauentag' => [$fixed(3, 8), 'Internationaler Frauentag'],
            'karfreitag' => [$easter->subDays(2), 'Karfreitag'],
            'ostersonntag' => [$easter, 'Ostersonntag'],
            'ostermontag' => [$easter->addDay(), 'Ostermontag'],
            'maifeiertag' => [$fixed(5, 1), 'Tag der Arbeit'],
            'himmelfahrt' => [$easter->addDays(39), 'Christi Himmelfahrt'],
            'pfingstsonntag' => [$easter->addDays(49), 'Pfingstsonntag'],
            'pfingstmontag' => [$easter->addDays(50), 'Pfingstmontag'],
            'fronleichnam' => [$easter->addDays(60), 'Fronleichnam'],
            'mariaehimmelfahrt' => [$fixed(8, 15), 'Mariä Himmelfahrt'],
            'weltkindertag' => [$fixed(9, 20), 'Weltkindertag'],
            'einheit' => [$fixed(10, 3), 'Tag der Deutschen Einheit'],
            'reformationstag' => [$fixed(10, 31), 'Reformationstag'],
            'allerheiligen' => [$fixed(11, 1), 'Allerheiligen'],
            'busstag' => [$repentance, 'Buß- und Bettag'],
            'heiligabend' => [$fixed(12, 24), 'Heiligabend'],
            'weihnachten1' => [$fixed(12, 25), '1. Weihnachtstag'],
            'weihnachten2' => [$fixed(12, 26), '2. Weihnachtstag'],
            'silvester' => [$fixed(12, 31), 'Silvester'],
        ];
    }

    /** Ostersonntag nach der gregorianischen Osterformel. */
    public static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day);
    }
}
