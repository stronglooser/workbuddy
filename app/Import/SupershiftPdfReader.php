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
        return PdfText::accepts($content);
    }

    /**
     * @return list<ImportedEvent> nach Tag sortiert
     *
     * @throws UnreadableCalendar
     */
    public function read(string $content): array
    {
        $events = [];

        foreach (PdfText::pages($content) as $texts) {
            foreach ($this->page($texts) as $event) {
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
