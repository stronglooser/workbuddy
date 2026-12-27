<?php

namespace Tests\Support;

/**
 * Baut eine kleine PDF im Aufbau eines Zeitnachweises, mit erfundenen Daten.
 * Nur der Seiteninhalt zählt; der Leser der App braucht kein Inhaltsverzeichnis.
 */
final class TimesheetPdf
{
    /** Spalte => Abstand vom linken Rand, wie im Nachweis der Zeitwirtschaft. */
    private const X = [
        'day' => 45.35, 'text' => 73.70, 'from' => 153.07, 'to' => 181.42, 'actual' => 209.76, 'flex' => 252.28,
        'credit' => 294.80, 'overtime' => 337.32, 'vacation' => 378.43, 'standby' => 420.95, 'rest' => 463.47,
        'night' => 505.99, 'sunday' => 549.92, 'holiday' => 591.03, 'voluntary' => 633.55, 'holiday_time' => 676.07, 'plan' => 718.59,
    ];

    private const HEADERS = [
        'day' => ['Tag'], 'text' => ['Beschreibung'], 'from' => ['von'], 'to' => ['bis'], 'actual' => ['Ist-Std.'],
        'flex' => ['Gleit-zeit'], 'credit' => ['JAZK-Std.'], 'overtime' => ['Über-std.'], 'vacation' => ['Urlaubs-', 'schichten'],
        'standby' => ['Bereit-sch. ', '50%'], 'rest' => ['Ruhe ', '30%'], 'night' => ['Nacht 20%'], 'sunday' => ['Sonntag ', '25%'],
        'holiday' => ['Feiertag ', '35%'], 'voluntary' => ['Freiw.-Std.'], 'holiday_time' => ['Freiz. ', 'Feiertag'], 'plan' => ['TAZP'],
    ];

    private const WEEKDAYS = ['SO', 'MO', 'DI', 'MI', 'DO', 'FR', 'SA'];

    /**
     * @param  list<array<string, mixed>>  $rows  je Zeile: day, text, from, to, plan und Stundenspalten; ohne day eine Zusatzzeile
     * @param  array<string, float>  $sums
     * @param  array<string, ?float>  $previous
     * @param  array<string, ?float>  $current
     */
    public static function make(string $from, string $to, array $rows, array $sums = [], array $previous = [], array $current = [], ?string $provisionalFrom = null, int $splitFirstPageAfter = 0): string
    {
        [$year, $month] = array_map('intval', explode('-', $from));
        $date = fn (string $ymd) => implode('.', array_reverse(explode('-', $ymd)));

        // Die zweite Hälfte der Tabelle liegt wie im Original zuerst in der Datei.
        $half = (int) ceil(count($rows) / 2);
        $second = self::table(array_slice($rows, $half), $year, $month, 513.0, $sums, $previous, $current, $date($to));

        $first = self::text(42.52, 550.9, 18, 'Zeitnachweis')
            .self::text(44.65, 530.3, 10, 'vom').self::text(65.91, 530.3, 10, $date($from))
            .self::text(121.9, 530.3, 10, 'bis').self::text(137.49, 530.3, 10, $date($to))
            // Angaben zur Person stehen im Kopf; der Leser darf sie nicht übernehmen.
            .self::text(569.76, 537.8, 8, 'Personalnummer').self::text(569.76, 523.4, 10, '00001234')
            .self::text(42.52, 480.7, 10, 'Frau').self::text(42.52, 466.5, 10, 'Erika Musterfrau')
            .($provisionalFrom ? self::text(42.52, 323.4, 10, 'Die Ergebnisse sind vorläufig ab:').self::text(195.59, 323.4, 10, $date($provisionalFrom)) : '')
            .self::table(array_slice($rows, 0, $splitFirstPageAfter ?: $half), $year, $month, 440.0);

        // Wie bei vollen Seiten im Original: Der Rest der ersten Seite liegt als eigener Teil ohne Tabellenkopf in der Datei.
        $rest = '';

        if ($splitFirstPageAfter > 0) {
            $y = 440.0 - 18.7 - 11.34 * $splitFirstPageAfter;

            foreach (array_slice($rows, $splitFirstPageAfter, $half - $splitFirstPageAfter) as $row) {
                if (isset($row['day'])) {
                    $rest .= self::text(self::X['day'], $y, 8, sprintf('%02d', $row['day'])).self::text(56.69, $y, 8, 'MO');
                }

                $rest .= self::cells($row, $y);
                $y -= 11.34;
            }
        }

        return "%PDF-1.6\n".self::stream(3, $second).($rest === '' ? '' : self::stream(5, $rest)).self::stream(4, $first)."%%EOF\n";
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, float>|null  $sums  null: Seite ohne Summenzeile und Monatsübersicht
     */
    private static function table(array $rows, int $year, int $month, float $top, ?array $sums = null, array $previous = [], array $current = [], string $asOf = ''): string
    {
        $out = '';

        foreach (self::HEADERS as $key => $lines) {
            if (count($lines) === 2) {
                $out .= self::text(self::X[$key], $top + 4, 7, $lines[0]).self::text(self::X[$key], $top - 4, 7, $lines[1]);
            } else {
                $out .= self::text(self::X[$key], $top, 7, $lines[0]);
            }
        }

        $y = $top - 18.7;

        foreach ($rows as $row) {
            if (isset($row['day'])) {
                $weekday = self::WEEKDAYS[(int) date('w', mktime(0, 0, 0, $month, $row['day'], $year))];
                $out .= self::text(self::X['day'], $y, 8, sprintf('%02d', $row['day'])).self::text(56.69, $y, 8, $weekday);
            }

            $out .= self::cells($row, $y);
            $y -= 11.34;
        }

        if ($sums === null) {
            return $out;
        }

        $out .= self::text(self::X['day'], $y, 8, ' ').self::cells(['text' => 'Summe'] + $sums, $y);
        $y -= 29.4;
        $out .= self::text(42.52, $y, 12, "Monatsübersicht zum Stichtag {$asOf}");
        $y -= 16;
        $out .= self::text(45.35, $y, 8, 'Zeitkonten (Stand Vormonat)').self::text(229.61, $y, 8, 'Anzahl')
            .self::text(286.3, $y, 8, 'Zeitkonten (Aktuell)').self::text(470.55, $y, 8, 'Anzahl');

        foreach (array_unique([...array_keys($current), ...array_keys($previous)]) as $label) {
            $y -= 11.34;

            if (array_key_exists($label, $previous)) {
                $out .= self::text(45.35, $y, 8, $label).($previous[$label] === null ? '' : self::text(260.61, $y, 8, self::number($previous[$label])));
            }

            if (array_key_exists($label, $current)) {
                // Im Original stehen Bezeichnung und Wert nicht immer exakt auf einer Höhe.
                $out .= self::text(286.3, $y - 0.4, 8, $label).($current[$label] === null ? '' : self::text(498.89, $y, 8, self::number($current[$label])));
            }
        }

        return $out.self::text(42.52, $y - 30, 12, 'Abwesenheitsansprüche').self::text(303.13, $y - 57, 8, '14,00');
    }

    /** @param array<string, mixed> $row */
    private static function cells(array $row, float $y): string
    {
        $out = '';

        foreach ($row as $key => $value) {
            if ($key === 'day' || $value === null || ! isset(self::X[$key])) {
                continue;
            }

            $text = is_string($value) ? $value : self::number($value);
            // Zahlen stehen rechtsbündig, beginnen also ein Stück rechts von der Überschrift.
            $x = self::X[$key] + (is_string($value) ? 0 : 22.0 - 4.45 * strlen($text));
            $out .= self::text($x, $y, 8, $key === 'text' && ! isset($row['day']) && $value !== 'Summe' ? "  {$value}" : $text);
        }

        return $out;
    }

    private static function number(float|int $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    private static function text(float $x, float $y, int $size, string $text): string
    {
        $encoded = strtr(mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);

        return "BT\n/T1_0 1 Tf\n{$size} 0 0 {$size} {$x} {$y} Tm\n({$encoded})Tj\nET\n";
    }

    private static function stream(int $number, string $content): string
    {
        $packed = gzcompress($content);

        return "{$number} 0 obj\n<</Filter/FlateDecode/Length ".strlen($packed).">>stream\n{$packed}\nendstream\nendobj\n";
    }
}
