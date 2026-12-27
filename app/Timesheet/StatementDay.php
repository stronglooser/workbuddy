<?php

namespace App\Timesheet;

use Carbon\CarbonImmutable;

/**
 * Eine Tageszeile des Zeitnachweises, so wie sie dort steht.
 */
final class StatementDay
{
    /**
     * @param  list<string>  $also  weitere Bezeichnungen unter der Zeile, etwa der Name eines Feiertags
     * @param  array<string, float>  $values  Stundenspalten, Schlüssel wie in Reader::COLUMNS
     * @param  list<array{0: string, 1: string}>  $missions  Einsätze mit Beginn und Ende
     * @param  list<array{0: string, 1: string, 2: string}>  $details  weitere Unterzeilen mit Uhrzeit: Bezeichnung, Beginn, Ende
     */
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly string $text,
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly array $values = [],
        public readonly ?string $plan = null,
        public readonly array $also = [],
        public readonly array $missions = [],
        public readonly array $details = [],
    ) {}

    /** Wert einer Stundenspalte, null: Die Zelle ist leer. */
    public function value(string $key): ?float
    {
        return $this->values[$key] ?? null;
    }

    /** Auf das Jahresarbeitszeitkonto gebuchte Minuten. */
    public function creditedMinutes(): int
    {
        return (int) round(($this->values['credit'] ?? 0.0) * 60);
    }

    /** Die Bezeichnungen des Tages in einer Zeile; bei vielen Unterzeilen gekürzt. */
    public function label(): string
    {
        $also = array_values(array_unique($this->also));
        $shown = array_slice($also, 0, 2);
        $rest = count($also) - count($shown);

        return implode(', ', [$this->text, ...$shown]).($rest > 0 ? " und {$rest} weitere" : '');
    }

    /**
     * Unterzeilen mit Uhrzeit, deren Bezeichnung eines der Wörter enthält.
     *
     * @param  list<string>  $words
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function detailsNamed(array $words): array
    {
        return array_values(array_filter($this->details, function (array $detail) use ($words) {
            foreach ($words as $word) {
                if (mb_stripos($detail[0], $word) !== false) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'date' => $this->date->format('Y-m-d'),
            'text' => $this->text,
            'from' => $this->from,
            'to' => $this->to,
            'values' => $this->values,
            'plan' => $this->plan,
            'also' => $this->also,
            'missions' => $this->missions,
            'details' => $this->details,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            CarbonImmutable::parse($data['date'])->startOfDay(),
            (string) ($data['text'] ?? ''),
            $data['from'] ?? null,
            $data['to'] ?? null,
            array_map('floatval', $data['values'] ?? []),
            $data['plan'] ?? null,
            array_values($data['also'] ?? []),
            array_values($data['missions'] ?? []),
            array_values($data['details'] ?? []),
        );
    }
}
