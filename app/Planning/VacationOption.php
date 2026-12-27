<?php

namespace App\Planning;

use Carbon\CarbonImmutable;

/**
 * Ein Vorschlag für einen Urlaubsblock: welche Schichten des Jahresplans er
 * kostet, welcher Zeitraum zu beantragen ist und wie lange man damit am
 * Stück ohne Dienst ist.
 */
final class VacationOption
{
    /**
     * @param  list<CarbonImmutable>  $shifts  Schichten des Jahresplans, die als Urlaub zählen
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $buBefore  BU-Tage vor dem Urlaub
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $buAfter  BU-Tage nach dem Urlaub
     * @param  list<CarbonImmutable>  $dropped  Planschichten, die auf BU-Tage fallen
     */
    public function __construct(
        public readonly array $shifts,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?array $buBefore,
        public readonly ?array $buAfter,
        public readonly CarbonImmutable $freeFrom,
        public readonly CarbonImmutable $freeTo,
        public readonly array $dropped,
    ) {}

    /**
     * Einmal gerechnete Kennzahlen. Der Planer vergleicht tausende Varianten
     * miteinander; ohne diesen Merker rechnet jede Abfrage die Tage neu.
     *
     * @var array<string, int>
     */
    private array $memo = [];

    public function shiftCount(): int
    {
        return count($this->shifts);
    }

    /** Kalendertage des beantragten Urlaubs. */
    public function vacationDays(): int
    {
        return self::span($this->from, $this->to);
    }

    /** Kalendertage am Stück, an denen laut Jahresplan kein Dienst beginnt. */
    public function freeDays(): int
    {
        return $this->memo['free'] ??= self::span($this->freeFrom, $this->freeTo);
    }

    public function buDaysBefore(): int
    {
        return $this->buBefore ? self::span(...$this->buBefore) : 0;
    }

    public function buDaysAfter(): int
    {
        return $this->buAfter ? self::span(...$this->buAfter) : 0;
    }

    public function buDays(): int
    {
        return $this->memo['bu'] ??= $this->buDaysBefore() + $this->buDaysAfter();
    }

    /** Samstage und Sonntage in der freien Zeit. */
    public function weekendDays(): int
    {
        if (isset($this->memo['weekend'])) {
            return $this->memo['weekend'];
        }

        $count = 0;

        for ($date = $this->freeFrom; $date->lte($this->freeTo); $date = $date->addDay()) {
            $count += $date->isoWeekday() >= 6 ? 1 : 0;
        }

        return $this->memo['weekend'] = $count;
    }

    /** Ist diese Variante bei gleichem Einsatz mindestens so gut wie die andere und irgendwo besser? */
    public function beats(self $other): bool
    {
        $notWorse = $this->shiftCount() <= $other->shiftCount()
            && $this->buDays() <= $other->buDays()
            && $this->freeDays() >= $other->freeDays();

        $better = $this->shiftCount() < $other->shiftCount()
            || $this->buDays() < $other->buDays()
            || $this->freeDays() > $other->freeDays();

        return $notWorse && $better;
    }

    public static function span(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) round($from->diffInDays($to)) + 1;
    }
}
