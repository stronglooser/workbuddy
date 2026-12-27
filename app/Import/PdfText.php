<?php

namespace App\Import;

/**
 * Holt den Text aus einer PDF, Stück für Stück mit Position auf der Seite.
 * Eigener Leser ohne Bibliothek: Er versteht unverschlüsselte PDFs, deren
 * Seiten als gewöhnlicher Text vorliegen, keine gescannten Seiten.
 */
final class PdfText
{
    public static function accepts(string $content): bool
    {
        return str_starts_with(ltrim(substr($content, 0, 1024)), '%PDF');
    }

    /**
     * Die Textstücke je Seiteninhalt. Die Reihenfolge der Seiten folgt der
     * Ablage in der Datei, nicht unbedingt der Seitenzahl.
     *
     * @return list<list<array{x: float, y: float, size: float, text: string, color: ?string}>>
     */
    public static function pages(string $content): array
    {
        return array_map(self::texts(...), self::streams($content));
    }

    /**
     * Die Seiteninhalte der PDF, entpackt.
     *
     * @return list<string>
     */
    private static function streams(string $content): array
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
            $data = substr($content, $start, $end - $start);

            if (str_contains($head, 'FlateDecode')) {
                // Schrittweise entpacken: Das verträgt den Zeilenumbruch hinter den Daten, ohne
                // dass ein Byte der Daten selbst abgeschnitten wird, das zufällig wie einer aussieht.
                $inflater = inflate_init(ZLIB_ENCODING_DEFLATE);
                $data = @inflate_add($inflater, $data);

                if ($data === false || $data === '') {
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
    private static function texts(string $stream): array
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
                        $ctm = self::multiply($numbers, $ctm);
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
                        $tm = self::multiply([1.0, 0.0, 0.0, 1.0, $numbers[0], $numbers[1]], $tm);
                    }
                    break;
                case 'sc':
                case 'scn':
                case 'rg':
                    if (count($numbers) === 3) {
                        $color = self::hex($numbers);
                    }
                    break;
                case 'Tj':
                case 'TJ':
                case "'":
                case '"':
                    $text = '';

                    foreach ($operands as $operand) {
                        if ($operand[0] === '(') {
                            $text .= self::literal($operand);
                        } elseif ($operand[0] === '<') {
                            $text .= (string) @hex2bin(preg_replace('/\s+/', '', substr($operand, 1, -1)));
                        }
                    }

                    if ($text !== '') {
                        $matrix = self::multiply($tm, $ctm);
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
     * @param  list<float>  $a
     * @param  list<float>  $b
     * @return list<float>
     */
    private static function multiply(array $a, array $b): array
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

    private static function literal(string $token): string
    {
        return preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', fn (array $m) => match (true) {
            ctype_digit($m[1]) => chr(octdec($m[1]) & 0xFF),
            $m[1] === 'n', $m[1] === 'r', $m[1] === 't' => ' ',
            default => $m[1],
        }, substr($token, 1, -1));
    }

    /** @param list<float> $rgb Anteile von 0 bis 1 */
    private static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...array_map(fn (float $v) => (int) round(max(0.0, min(1.0, $v)) * 255), $rgb));
    }
}
