<?php

namespace App\Schedule;

use Carbon\CarbonImmutable;

/**
 * Ein Tag, wie ihn die Übersicht für Familie und Freunde zeigt: nur Bezeichnung
 * und Zeiten, keine Notizen und keine Einteilung.
 */
final class SharedDay
{
    /**
     * @param  list<PlannedShift>  $shifts  feste Dienste
     * @param  list<PlannedShift>  $possible  mögliche Dienste nach Rhythmus, noch nicht bestätigt
     * @param  string|null  $absence  Bezeichnung der Abwesenheit
     */
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly array $shifts,
        public readonly array $possible,
        public readonly ?string $absence,
        public readonly bool $course,
        public readonly ?string $holiday,
    ) {}

    public function hasDuty(): bool
    {
        foreach ($this->shifts as $shift) {
            if (! $shift->type->side) {
                return true;
            }
        }

        return false;
    }

    public function isPossible(): bool
    {
        return $this->possible !== [];
    }

    public function isEmpty(): bool
    {
        return $this->shifts === [] && $this->possible === [] && $this->absence === null;
    }

    /** Aussehen des Tages im Monatsraster, wie im eigenen Kalender. */
    public function cssClass(): string
    {
        return match (true) {
            $this->hasDuty() => 'day-shift',
            $this->course => 'day-course',
            $this->absence !== null => 'day-absence',
            $this->shifts !== [] => 'day-side',
            $this->isPossible() => 'day-possible',
            default => '',
        };
    }

    /** Der Tag in Worten, für Vorleseprogramme. */
    public function label(): string
    {
        $parts = [$this->date->isoFormat('dddd, D. MMMM')];

        foreach ($this->shifts as $shift) {
            $parts[] = $shift->type->name;
        }

        if ($this->absence !== null) {
            $parts[] = $this->absence;
        }

        if ($this->isPossible()) {
            $parts[] = 'möglicher Dienst';
        }

        if ($this->holiday !== null) {
            $parts[] = $this->holiday;
        }

        return implode(', ', $parts);
    }
}
