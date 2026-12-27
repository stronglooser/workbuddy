<?php

namespace App\Timesheet;

use Carbon\CarbonImmutable;

/**
 * Ein gelesener Zeitnachweis: Tageszeilen, Summenzeile und Kontostände.
 * Angaben zur Person stehen hier bewusst nicht.
 */
final class Statement
{
    /**
     * @param  array<string, StatementDay>  $days  Schlüssel Y-m-d
     * @param  array<string, float>  $sums  Summenzeile, Schlüssel wie in Reader::COLUMNS
     * @param  array<string, ?float>  $previous  Zeitkonten zum Stand des Vormonats, nach Bezeichnung
     * @param  array<string, ?float>  $current  Zeitkonten zum Stichtag, nach Bezeichnung
     */
    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly array $days,
        public readonly array $sums = [],
        public readonly array $previous = [],
        public readonly array $current = [],
        public readonly ?CarbonImmutable $asOf = null,
        public readonly ?CarbonImmutable $provisionalFrom = null,
    ) {}

    public function month(): CarbonImmutable
    {
        return $this->from->startOfMonth();
    }

    /** Reicht der Nachweis bis zum Monatsende? */
    public function coversMonth(): bool
    {
        return $this->to->isSameDay($this->from->endOfMonth());
    }

    /**
     * Tage des Zeitraums, die in der Tabelle fehlen. Dann wurde der Nachweis nicht vollständig gelesen.
     *
     * @return list<CarbonImmutable>
     */
    public function missingDays(): array
    {
        $missing = [];

        for ($date = $this->from; $date->lte($this->to); $date = $date->addDay()) {
            if (! isset($this->days[$date->format('Y-m-d')])) {
                $missing[] = $date;
            }
        }

        return $missing;
    }

    public function isComplete(): bool
    {
        return $this->missingDays() === [];
    }

    public function isProvisionalOn(CarbonImmutable $date): bool
    {
        return $this->provisionalFrom !== null && $date->gte($this->provisionalFrom);
    }

    /** Summe einer Stundenspalte über alle Tageszeilen. */
    public function total(string $key): float
    {
        return round(array_sum(array_map(fn (StatementDay $day) => $day->value($key) ?? 0.0, $this->days)), 2);
    }

    /** Kontostand zum Stichtag; null: Das Konto steht nicht im Nachweis. Ein leeres Feld zählt als 0. */
    public function balance(string $label): ?float
    {
        return array_key_exists($label, $this->current) ? (float) $this->current[$label] : null;
    }

    public function previousBalance(string $label): ?float
    {
        return array_key_exists($label, $this->previous) ? (float) $this->previous[$label] : null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'from' => $this->from->format('Y-m-d'),
            'to' => $this->to->format('Y-m-d'),
            'as_of' => $this->asOf?->format('Y-m-d'),
            'provisional_from' => $this->provisionalFrom?->format('Y-m-d'),
            'days' => array_values(array_map(fn (StatementDay $day) => $day->toArray(), $this->days)),
            'sums' => $this->sums,
            'previous' => $this->previous,
            'current' => $this->current,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $days = [];

        foreach ($data['days'] ?? [] as $row) {
            $day = StatementDay::fromArray($row);
            $days[$day->date->format('Y-m-d')] = $day;
        }

        $date = fn (?string $value) => $value ? CarbonImmutable::parse($value)->startOfDay() : null;

        return new self(
            $date($data['from']),
            $date($data['to']),
            $days,
            array_map('floatval', $data['sums'] ?? []),
            $data['previous'] ?? [],
            $data['current'] ?? [],
            $date($data['as_of'] ?? null),
            $date($data['provisional_from'] ?? null),
        );
    }
}
