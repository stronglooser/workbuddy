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

    /** Hochzählen, wenn der Leser mehr oder anderes liest: Gespeicherte Nachweise werden dann aus der PDF neu eingelesen. */
    public const VERSION = 3;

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

        $pages = array_map($this->lines(...), PdfText::pages($content));

        // Die Spalten stehen auf jeder Seite an derselben Stelle. Der Inhalt einer Seite kann in der
        // PDF in mehreren Teilen liegen; ein Teil ohne Tabellenkopf nutzt die Spalten der anderen.
        $columns = [];

        foreach ($pages as $lines) {
            $columns = $columns ?: $this->columns($lines);
        }

        foreach ($pages as $lines) {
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

            if ($columns !== [] && ($rows = $this->table($lines, $columns))) {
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
            $key = $row['day'] !== null && checkdate($from->month, $row['day'], $from->year)
                ? $from->setDay($row['day'])->format('Y-m-d')
                : null;

            if ($row['day'] !== null && $key === null) {
                continue;
            }

            if ($key !== null && ! isset($days[$key])) {
                $open = $key;
                $days[$open] = ['text' => $row['text'], 'from' => $row['from'], 'to' => $row['to'], 'values' => $row['values'], 'plan' => $row['plan'], 'also' => [], 'missions' => [], 'details' => []];
            } elseif ($key === null && $row['text'] === 'Summe') {
                $sums = $row['values'];
                $open = null;
            } elseif (($key ?? $open) !== null && $row['text'] !== '') {
                // Unterzeile, oder derselbe Tag steht ein zweites Mal da (Feiertag plus weitere Buchung).
                $open = $key ?? $open;
                $timed = $row['from'] && $row['to'] && ! ($row['from'] === '00:00' && $row['to'] === '00:00');

                if (mb_strtoupper($row['text']) === 'EINSATZ') {
                    if ($timed) {
                        $days[$open]['missions'][] = [$row['from'], $row['to']];
                    }

                    continue;
                }

                $days[$open]['also'][] = $row['text'];
                $days[$open]['values'] += $row['values'];

                if ($timed) {
                    $last = array_key_last($days[$open]['details']);

                    // Über Mitternacht steht dieselbe Tätigkeit in zwei Zeilen.
                    if ($last !== null && $days[$open]['details'][$last][0] === $row['text'] && $days[$open]['details'][$last][2] === '00:00' && $row['from'] === '00:00') {
                        $days[$open]['details'][$last][2] = $row['to'];
                    } else {
                        $days[$open]['details'][] = [$row['text'], $row['from'], $row['to']];
                    }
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
            $word = trim(preg_replace('/\s+/u', ' ', mb_convert_encoding($text['text'], 'UTF-8', 'Windows-1252')));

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
     * Höhe der Kopfzeile der Tagestabelle auf der Seite, null: Dieser Teil hat keinen Tabellenkopf.
     *
     * @param  list<list<array{x: float, y: float, text: string}>>  $lines
     */
    private function headerY(array $lines): ?float
    {
        foreach ($lines as $line) {
            $words = array_column($line, 'text');

            if (in_array('Tag', $words, true) && in_array('TAZP', $words, true)) {
                return $line[0]['y'];
            }
        }

        return null;
    }

    /**
     * Die Spalten der Tagestabelle: linker Rand => Schlüssel.
     *
     * @param  list<list<array{x: float, y: float, text: string}>>  $lines
     * @return array<int, string>
     */
    private function columns(array $lines): array
    {
        $headerY = $this->headerY($lines);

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

        return $columns;
    }

    /**
     * Die Zeilen der Tagestabelle eines Seitenteils, nach Spalten zerlegt.
     *
     * @param  list<list<array{x: float, y: float, text: string}>>  $lines
     * @param  array<int, string>  $columns
     * @return list<array{day: ?int, text: string, from: ?string, to: ?string, values: array<string, float>, plan: ?string}>
     */
    private function table(array $lines, array $columns): array
    {
        $headerY = $this->headerY($lines);
        // Ohne eigenen Tabellenkopf zählt nur, was sicher eine Tabellenzeile ist.
        $strict = $headerY === null;
        $afterDay = false;
        $rows = [];

        foreach ($lines as $line) {
            if ($headerY !== null && $line[0]['y'] >= $headerY - 6.0) {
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

            $isDay = $row['day'] !== null && ($row['plan'] !== null || $row['text'] !== '');
            $known = $isDay || in_array(mb_strtoupper($row['text']), ['EINSATZ', 'SUMME'], true);

            // Unterzeilen tragen wie Tageszeilen das Kürzel des Tages; so sind sie auch am Seitenanfang sicher erkennbar.
            $subRow = $row['day'] === null && $row['text'] !== '' && $row['values'] === [] && ($afterDay || $row['plan'] !== null);

            if ($strict ? ($known || $subRow) : ($row['day'] !== null || $row['text'] !== '')) {
                $rows[] = $row;
            }

            $afterDay = $isDay || ($afterDay && $row['text'] !== '' && mb_strtoupper($row['text']) !== 'SUMME');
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

            // Darunter folgen andere Tabellen der Monatsübersicht.
            if (array_intersect(array_column($line, 'text'), ['Abwesenheitsansprüche', 'Zeitumbuchungsvorgaben']) !== []) {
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
