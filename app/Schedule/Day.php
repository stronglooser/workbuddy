<?php

namespace App\Schedule;

use App\Models\Absence;
use Carbon\CarbonImmutable;

final class Day
{
    /**
     * @param  list<PlannedShift>  $shifts
     */
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly array $shifts,
        public readonly ?Absence $absence,
    ) {}

    /** @return list<PlannedShift> */
    public function activeShifts(): array
    {
        return array_values(array_filter($this->shifts, fn (PlannedShift $s) => $s->isActive()));
    }

    public function hasActiveShift(): bool
    {
        return $this->activeShifts() !== [];
    }

    /** Möglicher Diensttag nach Rhythmus, an dem noch nichts bestätigt und nichts anderes eingetragen ist. */
    public function isPossible(): bool
    {
        if ($this->absence || $this->hasActiveShift()) {
            return false;
        }

        foreach ($this->shifts as $shift) {
            if ($shift->isPossible()) {
                return true;
            }
        }

        return false;
    }

    public function hasManualShift(): bool
    {
        foreach ($this->activeShifts() as $shift) {
            if (! $shift->fromRule()) {
                return true;
            }
        }

        return false;
    }
}
