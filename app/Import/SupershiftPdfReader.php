<?php

namespace App\Import;

use Carbon\CarbonImmutable;

/**
 * Liest die Jahresübersicht, die Supershift als PDF ausgibt: zwölf
 * Monatsspalten, je Tag eine Zeile, Dienste als farbige Symbole neben dem Tag.
 * Namen und Uhrzeiten stehen nicht in der PDF, nur Symbol und Farbe.
 */
final class SupershiftPdfReader
{
    /** Farbnamen nach Farbton in Grad, jeweils bis zu dieser Grenze. */
    private const HUES = [20 => 'rot', 45 => 'orange', 70 => 'gelb', 170 => 'grün', 200 => 'türkis', 260 => 'blau', 300 => 'violett', 345 => 'pink', 360 => 'rot'];

    public static function accepts(string $content): bool
    {
        return str_starts_with(ltrim(substr($content, 0, 1024)), '%PDF');
    }

    /**
     * @return list<ImportedEvent> nach Tag sortiert
     *
     * @throws UnreadableCalendar
     */
    public function read(string $content): array
    {
        $events = [];

        foreach ($this->streams($content) as $stream) {
            foreach ($this->page($this->texts($stream)) as $event) {
                $events[$event->key()] = $event;
            }
        }

        if ($events === []) {
            throw new UnreadableCalendar('In der PDF finde ich keine Dienste. Unterstützt wird die Jahresübersicht aus Supershift.');
        }

        $events = array_values($events);
        usort($events, fn (ImportedEvent $a, ImportedEvent $b) => [$a->start, $a->title] <=> [$b->start, $b->title]);

        return $events;
    }

    /**
     * Die Seiteninhalte der PDF, entpackt.
     *
     * @return list<string>
     */
    private function streams(string $content): array
    {
        $streams = [];

        if (! preg_match_all('/stream\r?\n/', $content, $matches, PREG_OFFSET_CAPTURE)) {
            return [];
        }

        foreach ($matches[0] as [$marker, $offset]) {
            $start = $offset + strlen($marker);
            $end = strpos($content, 'endstream', $start);

            if ($end === false) {
                continue;
            }

            // Die Angaben zum Datenstrom stehen direkt davor.
            $head = substr($content, max(0, $offset - 400), min(400, $offset));
            $head = substr($head, (int) strrpos($head, ' obj'));
            $data = rtrim(substr($content, $start, $end - $start), "\r\n");

            if (str_contains($head, 'FlateDecode')) {
                $data = @gzuncompress($data);

                if ($data === false) {
                    continue;
                }
            } elseif (str_contains($head, '/Filter')) {
                continue;
            }

            // Nur Seiteninhalte mit Text, keine Schriften oder Bilder.
            if (preg_match('/\bBT\b/', $data) && preg_match('/\bTf\b/', $data) && preg_match('/\bT[jJ]\b/', $data)) {
                $streams[] = $data;
            }
        }

        return $streams;
    }

    /**
     * Alle Textstücke einer Seite mit Position, Schriftgröße und der zuletzt gesetzten Füllfarbe.
     *
     * @return list<array{x: float, y: float, size: float, text: string, color: ?string}>
     */
    private function texts(string $stream): array
    {
        preg_match_all('/\((?:\\\\.|[^\\\\()])*\)|<[0-9A-Fa-f\s]*>|[\[\]]|\/[^\s\/\[\]()<>]+|[-+]?(?:\d+\.?\d*|\.\d+)|[A-Za-z\'"*]+/s', $stream, $matches);

        $texts = [];
        $operands = [];
        $ctm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $stack = [];
        $tm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $color = null;

        foreach ($matches[0] as $token) {
            $first = $token[0];

            if ($first === '(' || $first === '<' || $first === '/' || $first === '[' || $first === ']' || is_numeric($token)) {
                $operands[] = $token;

                continue;
            }

            $numbers = array_map('floatval', array_values(array_filter($operands, 'is_numeric')));

            switch ($token) {
                case 'q':
                    $stack[] = $ctm;
                    break;
                case 'Q':
                    $ctm = array_pop($stack) ?? $ctm;
                    break;
                case 'cm':
                    if (count($numbers) === 6) {
                        $ctm = $this->multiply($numbers, $ctm);
                    }
                    break;
                case 'BT':
                    $tm = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
                    break;
                case 'Tm':
                    if (count($numbers) === 6) {
                        $tm = $numbers;
                    }
                    break;
                case 'Td':
                case 'TD':
                    if (count($numbers) === 2) {
                        $tm = $this->multiply([1.0, 0.0, 0.0, 1.0, $numbers[0], $numbers[1]], $tm);
                    }
                    break;
                case 'sc':
                case 'scn':
                case 'rg':
                    if (count($numbers) === 3) {
                        $color = $this->hex($numbers);
                    }
                    break;
                case 'Tj':
                case 'TJ':
                case "'":
                case '"':
                    $text = '';

                    foreach ($operands as $operand) {
                        if ($operand[0] === '(') {
                            $text .= $this->literal($operand);
                        } elseif ($operand[0] === '<') {
                            $text .= (string) @hex2bin(preg_replace('/\s+/', '', substr($operand, 1, -1)));
                        }
                    }

                    if ($text !== '') {
                        $matrix = $this->multiply($tm, $ctm);
                        $texts[] = [
                            'x' => $matrix[4],
                            'y' => $matrix[5],
                            'size' => sqrt($matrix[0] ** 2 + $matrix[1] ** 2),
                            'text' => $text,
                            'color' => $color,
                        ];
                    }
                    break;
            }

            $operands = [];
        }

        return $texts;
    }

    /**
     * Deutet eine Seite als Jahresübersicht.
     *
     * @param  list<array{x: float, y: float, size: float, text: string, color: ?string}>  $texts
     * @return list<ImportedEvent>
     */
    private function page(array $texts): array
    {
        // Das Jahr ist die größte vierstellige Zahl der Seite, die Überschrift.
        $year = null;
        $yearSize = 0.0;

        foreach ($texts as $text) {
            if (preg_match('/^(19|20)\d\d$/', $text['text']) && $text['size'] > $yearSize) {
                $year = (int) $text['text'];
                $yearSize = $text['size'];
            }
        }

        // Die Monatsspalten: überall dort, wo eine „1“ in der Größe der Tageszahlen steht.
        $ones = array_values(array_filter($texts, fn (array $t) => $t['text'] === '1' && $t['size'] < $yearSize));
        usort($ones, fn (array $a, array $b) => $a['x'] <=> $b['x']);

        if ($year === null || count($ones) !== 12) {
            return [];
        }

        $daySize = $ones[0]['size'];
        $columns = array_map(fn (array $t) => $t['x'], $ones);
        $width = ($columns[11] - $columns[0]) / 11;

        // Tageszahlen je Spalte mit ihrer Höhe auf der Seite.
        $days = [];

        foreach ($texts as $text) {
            if (! preg_match('/^([1-9]|[12]\d|3[01])$/', $text['text']) || abs($text['size'] - $daySize) > 0.5) {
                continue;
            }

            foreach ($columns as $month => $x) {
                if (abs($text['x'] - $x) < 1.0) {
                    $days[$month][] = ['day' => (int) $text['text'], 'y' => $text['y']];
                }
            }
        }

        $rowHeight = isset($days[0][1]) ? abs($days[0][0]['y'] - $days[0][1]['y']) : $daySize * 2;
        $events = [];

        foreach ($texts as $text) {
            $symbol = trim($text['text']);

            // Symbole stehen rechts neben der Tageszahl, alles andere bündig am Spaltenanfang.
            if ($symbol === '' || mb_strlen($symbol, '8bit') > 2 || $text['x'] < $columns[0] + 3.0) {
                continue;
            }

            // Die letzte Spalte, die links vom Symbol beginnt.
            $month = 0;

            foreach ($columns as $index => $x) {
                if ($text['x'] >= $x - 1.0) {
                    $month = $index;
                }
            }

            if ($text['x'] - $columns[$month] < 3.0 || $width < $text['x'] - $columns[$month]) {
                continue;
            }

            foreach ($days[$month] ?? [] as $day) {
                if (abs($day['y'] - $text['y']) < $rowHeight / 4 && checkdate($month + 1, $day['day'], $year)) {
                    $date = CarbonImmutable::create($year, $month + 1, $day['day'])->startOfDay();
                    $code = bin2hex($symbol);
                    $name = $this->colorName($text['color']);

                    $events[] = new ImportedEvent(
                        uid: 'supershift-pdf-'.$code.'-'.($text['color'] ?? ''),
                        title: $name ? "Symbol {$name}" : 'Symbol ohne Farbe',
                        start: $date,
                        end: $date->addDay(),
                        allDay: true,
                        color: $text['color'],
                        group: "pdf-{$code}-".($text['color'] ?? ''),
                    );

                    break;
                }
            }
        }

        return $events;
    }

    /**
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @return list<float>
     */
    private function multiply(array $a, array $b): array
    {
        return [
            $a[0] * $b[0] + $a[1] * $b[2],
            $a[0] * $b[1] + $a[1] * $b[3],
            $a[2] * $b[0] + $a[3] * $b[2],
            $a[2] * $b[1] + $a[3] * $b[3],
            $a[4] * $b[0] + $a[5] * $b[2] + $b[4],
            $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
        ];
    }

    private function literal(string $token): string
    {
        return preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', fn (array $m) => match (true) {
            ctype_digit($m[1]) => chr(octdec($m[1]) & 0xFF),
            $m[1] === 'n', $m[1] === 'r', $m[1] === 't' => ' ',
            default => $m[1],
        }, substr($token, 1, -1));
    }

    /** @param list<float> $rgb Anteile von 0 bis 1 */
    private function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...array_map(fn (float $v) => (int) round(max(0.0, min(1.0, $v)) * 255), $rgb));
    }

    private function colorName(?string $hex): ?string
    {
        if ($hex === null) {
            return null;
        }

        [$r, $g, $b] = array_map(fn (string $part) => hexdec($part) / 255, str_split(substr($hex, 1), 2));
        $max = max($r, $g, $b);
        $delta = $max - min($r, $g, $b);

        if ($delta < 0.08) {
            return $max < 0.25 ? 'schwarz' : 'grau';
        }

        $hue = match (true) {
            $max === $r => 60 * fmod(($g - $b) / $delta, 6),
            $max === $g => 60 * (($b - $r) / $delta + 2),
            default => 60 * (($r - $g) / $delta + 4),
        };
        $hue = $hue < 0 ? $hue + 360 : $hue;

        foreach (self::HUES as $limit => $name) {
            if ($hue <= $limit) {
                return $name;
            }
        }

        return null;
    }
}
