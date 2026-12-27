<?php

namespace App\Schedule;

use App\Models\Shift;
use App\Models\ShiftType;
use Carbon\CarbonImmutable;

/**
 * Ein Dienst im Kalender: entweder aus der Rotationsregel berechnet
 * (ohne Datensatz) oder ein gespeicherter Dienst.
 */
final class PlannedShift
{
    public function __construct(
        public readonly CarbonImmutable $date,
        public readonly ShiftType $type,
        public readonly CarbonImmutable $startsAt,
        public readonly CarbonImmutable $endsAt,
        public readonly string $origin,
        public readonly string $status,
        public readonly int $creditedMinutes,
        public readonly ?Shift $record = null,
        public bool $coveredByAbsence = false,
    ) {}

    public function fromRule(): bool
    {
        return $this->origin === Shift::ORIGIN_RULE;
    }

    public function isCancelled(): bool
    {
        return $this->status === Shift::STATUS_CANCELLED;
    }

    /** Möglicher Diensttag nach Rhythmus, noch nicht bestätigt. */
    public function isPossible(): bool
    {
        return $this->status === Shift::STATUS_POSSIBLE;
    }

    /** Findet der Dienst nach heutigem Stand statt? */
    public function isActive(): bool
    {
        return ! $this->isCancelled() && ! $this->isPossible() && ! $this->coveredByAbsence;
    }

    /** Dauer nach der Uhr an der Wand, ohne Zeitumstellung. */
    public function minutes(): int
    {
        return WallClock::minutesBetween($this->startsAt, $this->endsAt);
    }

    /** Angerechnete Arbeitszeit; kann von der Anwesenheit abweichen. */
    public function credited(): int
    {
        return $this->creditedMinutes;
    }

    /** Schlüssel für Aktionen im Kalender. */
    public function key(): string
    {
        return $this->record ? 's'.$this->record->id : 'r'.$this->date->format('Y-m-d');
    }

    public function note(): ?string
    {
        return $this->record?->note;
    }

    public function timeLabel(): string
    {
        return $this->startsAt->format('H:i').' – '.$this->endsAt->format('H:i');
    }
}
