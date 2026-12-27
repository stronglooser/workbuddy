<?php

namespace App\Timesheet;

use App\Import\PdfText;
use Carbon\CarbonImmutable;

/**
 * Liest den monatlichen Zeitnachweis der Zeitwirtschaft aus der PDF: die
 * Tabelle „Einzelergebnisse pro Tag", die Summenzeile und die Zeitkonten.
 * Name, Anschrift und Personalnummer im Kopf der PDF werden nicht gelesen.
 */
final class Reader
{
    /** Überschrift der Spalte (erste Zeile) => Schlüssel. */
    public const COLUMNS = [
        'Tag' => 'day',
        'Beschreibung' => 'text',
        'von' => 'from',
        'bis' => 'to',
        'Ist-Std.' => 'actual',
        'Gleit-zeit' => 'flex',
        'JAZK-Std.' => 'credit',
        'Über-std.' => 'overtime',
        'Urlaubs-' => 'vacation',
        'Bereit-sch.' => 'standby',
        'Ruhe' => 'rest',
        'Nacht 20%' => 'night',
        'Sonntag' => 'sunday',
        'Feiertag' => 'holiday',
        'Freiw.-Std.' => 'voluntary',
        'Freiz.' => 'holiday_time',
        'TAZP' => 'plan',
    ];

    /** Bezeichnungen der Stundenspalten für die Anzeige. */
    public const LABELS = [
        'actual' => 'Ist-Stunden',
        'flex' => 'Gleitzeit',
        'credit' => 'JAZK-Stunden',
        'overtime' => 'Überstunden',
        'vacation' => 'Urlaubsschichten',
        'standby' => 'Bereitschaft 50 %',
        'rest' => 'Ruhe 30 %',
        'night' => 'Nacht 20 %',
        'sunday' => 'Sonntag 25 %',
        'holiday' => 'Feiertag 35 %',
        'voluntary' => 'Freiwilligen-Stunden',
        'holiday_time' => 'Freizeit Feiertag',
    ];

    private const DATE = '/^(\d{2})\.(\d{2})\.(\d{4})$/';

    public static function accepts(string $content): bool
    {
        return PdfText::accepts($content);
    }

    /** @throws UnreadableTimesheet */
    public function read(string $content): Statement
    {
        $from = $to = $asOf = $provisional = null;
        $tables = [];
        $previous = $current = [];

        foreach (PdfText::pages($content) as $texts) {
            $lines = $this->lines($texts);

            foreach ($lines as $line) {
                $words = array_column($line, 'text');
                $dates = array_values(array_filter($words, fn (string $w) => preg_match(self::DATE, $w) === 1));

                if (in_array('vom', $words, true) && count($dates) >= 2) {
                    [$from, $to] = [$this->date($dates[0]), $this->date($dates[1])];
                }

                if ($dates !== [] && $this->contains($words, 'vorläufig ab')) {
                    $provisional = $this->date($dates[0]);
                }

                foreach ($words as $word) {
                    if (preg_match('/^Monatsübersicht zum Stichtag\s+(\d{2}\.\d{2}\.\d{4})$/u', $word, $m)) {
                        $asOf = $this->date($m[1]);
                    }
                }
            }

            if ($rows = $this->table($lines)) {
                $tables[] = $rows;
            }

            [$before, $now] = $this->accounts($lines);
            $previous += $before;
            $current += $now;
        }

        if (! $from || ! $to || $tables === []) {
            throw new UnreadableTimesheet('Das sieht nicht nach einem Zeitnachweis aus: Zeitraum oder Tagestabelle fehlen.');
        }

        // Die Seiten liegen nicht immer in der Reihenfolge der Seitenzahlen in der Datei.
        usort($tables, fn (array $a, array $b) => $this->firstDay($a) <=> $this->firstDay($b));

        $days = [];
        $sums = [];
        $open = null;

        foreach (array_merge(...$tables) as $row) {
            if ($row['day'] !== null) {
                if (! checkdate($from->month, $row['day'], $from->year)) {
                    continue;
                }

                $open = $from->setDay($row['day'])->format('Y-m-d');
                $days[$open] = ['text' => $row['text'], 'from' => $row['from'], 'to' => $row['to'], 'values' => $row['values'], 'plan' => $row['plan'], 'also' => [], 'missions' => []];
            } elseif ($row['text'] === 'Summe') {
                $sums = $row['values'];
                $open = null;
            } elseif ($open !== null && $row['text'] !== '') {
                if (mb_strtoupper($row['text']) === 'EINSATZ') {
                    if ($row['from'] && $row['to']) {
                        $days[$open]['missions'][] = [$row['from'], $row['to']];
                    }
                } else {
                    $days[$open]['also'][] = $row['text'];
                }
            }
        }

        if ($days === []) {
            throw new UnreadableTimesheet('Im Zeitnachweis finde ich keine Tageszeilen.');
        }

        ksort($days);

        foreach ($days as $key => $day) {
            $days[$key] = StatementDay::fromArray(['date' => $key] + $day);
        }

        return new Statement($from, $to, $days, $sums, $previous, $current, $asOf, $provisional);
    }

    /**
     * Textstücke einer Seite, zu Zeilen gruppiert, von oben nach unten und links nach rechts.
     *
     * @param  list<array{x: float, y: float, size: float, text: string, color: ?string}>  $texts
     * @return list<list<array{x: float, y: float, text: string}>>
     */
    private function lines(array $texts): array
    {
        $clean = [];

        foreach ($texts as $text) {
            $word = trim(mb_convert_encoding($text['text'], 'UTF-8', 'Windows-1252'));

            if ($word !== '') {
                $clean[] = ['x' => $text['x'], 'y' => $text['y'], 'text' => $word];
            }
        }

        usort($clean, fn (array $a, array $b) => [$b['y'], $a['x']] <=> [$a['y'], $b['x']]);

        $lines = [];
        $top = null;

        foreach ($clean as $text) {
            if ($top === null || $top - $text['y'] > 2.0) {
                $lines[] = [];
                $top = $text['y'];
            }

            $lines[array_key_last($lines)][] = $text;
        }

        foreach ($lines as $index => $line) {
            usort($line, fn (array $a, array $b) => $a['x'] <=> $b['x']);
            $lines[$index] = $line;
        }

        return $lines;
    }

    /**
     * Die Zeilen der Tagestabelle einer Seite, nach Spalten zerlegt.
     *
     * @param  list<list<array{x: float, y: float, text: string}>>  $lines
     * @return list<array{day: ?int, text: string, from: ?string, to: ?string, values: array<string, float>, plan: ?string}>
     */
    private function table(array $lines): array
    {
        $headerY = null;

        foreach ($lines as $line) {
            $words = array_column($line, 'text');

            if (in_array('Tag', $words, true) && in_array('TAZP', $words, true)) {
                $headerY = $line[0]['y'];
                break;
            }
        }

        if ($headerY === null) {
            return [];
        }

        // Die Überschriften sind zweizeilig; je Spalte gilt die obere Zeile.
        $columns = [];

        foreach ($lines as $line) {
            foreach ($line as $text) {
                $x = (int) round($text['x']);

                if (abs($text['y'] - $headerY) <= 6.0 && ! isset($columns[$x]) && isset(self::COLUMNS[$text['text']])) {
                    $columns[$x] = self::COLUMNS[$text['text']];
                }
            }
        }

        ksort($columns);
        $rows = [];

        foreach ($lines as $line) {
            if ($line[0]['y'] >= $headerY - 6.0) {
                continue;
            }

            if (str_starts_with($line[0]['text'], 'Monatsübersicht')) {
                break;
            }

            $row = ['day' => null, 'text' => '', 'from' => null, 'to' => null, 'values' => [], 'plan' => null];

            foreach ($line as $text) {
                $key = null;

                // Zahlen stehen rechtsbündig in ihrer Spalte, beginnen also rechts von der Überschrift.
                foreach ($columns as $x => $name) {
                    if ($text['x'] >= $x - 1.5) {
                        $key = $name;
                    }
                }

                $word = $text['text'];

                match (true) {
                    $key === null => null,
                    $key === 'day' => preg_match('/^\d{1,2}$/', $word) ? $row['day'] = (int) $word : null,
                    $key === 'text' => $row['text'] = trim($row['text'].' '.$word),
                    $key === 'from', $key === 'to' => preg_match('/^\d{2}:\d{2}$/', $word) ? $row[$key] = $word : null,
                    $key === 'plan' => $row['plan'] = $word,
                    default => preg_match('/^-?\d+(\.\d{3})*,\d+$/', $word)
                        ? $row['values'][$key] = (float) str_replace(['.', ','], ['', '.'], $word)
                        : null,
                };
            }

            if ($row['day'] !== null || $row['text'] !== '') {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Die Zeitkonten der Monatsübersicht: links der Stand des Vormonats, rechts der aktuelle.
     *
     * @param  list<list<array{x: float, y: float, text: string}>>  $lines
     * @return array{0: array<string, ?float>, 1: array<string, ?float>}
     */
    private function accounts(array $lines): array
    {
        $split = null;
        $previous = $current = [];

        foreach ($lines as $line) {
            if ($split === null) {
                foreach ($line as $text) {
                    if ($text['text'] === 'Zeitkonten (Aktuell)') {
                        $split = $text['x'] - 1.5;
                    }
                }

                continue;
            }

            if (str_starts_with($line[0]['text'], 'Abwesenheitsansprüche')) {
                break;
            }

            foreach ([false, true] as $right) {
                $label = null;
                $number = null;

                foreach ($line as $text) {
                    if (($text['x'] >= $split) !== $right) {
                        continue;
                    }

                    if (preg_match('/^-?\d+(\.\d{3})*,\d+$/', $text['text'])) {
                        $number = (float) str_replace(['.', ','], ['', '.'], $text['text']);
                    } else {
                        $label ??= $text['text'];
                    }
                }

                if ($label !== null && ! preg_match(self::DATE, $label) && ! str_starts_with($label, 'Seite')) {
                    $right ? $current[$label] = $number : $previous[$label] = $number;
                }
            }
        }

        return [$previous, $current];
    }

    /** @param list<array{day: ?int}> $rows */
    private function firstDay(array $rows): int
    {
        foreach ($rows as $row) {
            if ($row['day'] !== null) {
                return $row['day'];
            }
        }

        return 99;
    }

    /** @param list<string> $words */
    private function contains(array $words, string $needle): bool
    {
        foreach ($words as $word) {
            if (str_contains($word, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function date(string $value): CarbonImmutable
    {
        preg_match(self::DATE, $value, $m);

        return CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
    }
}
