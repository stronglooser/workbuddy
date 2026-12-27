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

    /** Alle Bezeichnungen des Tages in einer Zeile. */
    public function label(): string
    {
        return implode(', ', [$this->text, ...$this->also]);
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
        );
    }
}
